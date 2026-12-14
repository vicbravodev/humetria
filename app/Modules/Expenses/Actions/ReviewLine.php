<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Actions\RecordAudit;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Jobs\ExpenseReceiptRejected;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Support\AccountingStep;
use App\Modules\Expenses\Support\ProofClosing;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Accounting, or the owner in its place, reviews one receipt of what was spent (diseño §5.4, decided by Victor), never the
 * request whole: accepted, it counts; rejected, with a reason the person reads and the logs never, it goes back to them to
 * replace or take out, and the request stays alive. The last one accepted closes the review (ProofClosing).
 */
final readonly class ReviewLine
{
    public function __construct(private AccountingStep $step, private ProofClosing $closing, private RecordAudit $audit) {}

    /**
     * @throws ModelNotFoundException<ExpenseLine> when the company has no such receipt
     * @throws AuthorizationException when whoever decides asked for it
     * @throws ValidationException a rejection without its reason
     * @throws AlreadyDecided when it was reviewed first, or the request is no longer in review
     */
    public function handle(string $lineId, bool $accept, Decider $by, ?string $reason): ExpenseLine
    {
        $reason = trim($reason ?? '');

        if (! $accept && (mb_strlen($reason) < 5 || mb_strlen($reason) > 500)) {
            throw ValidationException::withMessages(['reason' => 'Explica el motivo del rechazo, entre 5 y 500 caracteres.']);
        }

        $requestId = ExpenseLine::query()->where('phase', LinePhase::Actual)->findOrFail($lineId, ['request_id'])->request_id;

        $line = DB::transaction(function () use ($requestId, $lineId, $accept, $by, $reason): ExpenseLine {
            $request = $this->step->hold($requestId, $by, RequestStatus::InReview);
            $line = ExpenseLine::query()->findOrFail($lineId);

            if ($line->status !== LineStatus::Pending) {
                throw new AlreadyDecided;
            }

            $line->update($accept ? ['status' => LineStatus::Accepted, 'reviewed_at' => now()] : ['status' => LineStatus::Rejected, 'rejection_reason' => $reason, 'reviewed_at' => now()]);
            $this->audit->handle($by->isOwner ? 'expenses.decided_by_owner' : ($accept ? 'expenses.receipt_accepted' : 'expenses.receipt_rejected'), $request, [
                'employee_id' => $request->employee_id,
                'line_id' => $line->id,
                'amount_cents' => $line->amount_cents,
                ...($by->isOwner ? ['accepted' => $accept, ...$this->step->own($request, $by)] : []),
            ]);

            $accept ? $this->closing->closeIfDone($request) : ExpenseReceiptRejected::dispatch($line->tenant_id, $line->id);

            return $line;
        });

        Log::info('expenses.receipt_reviewed', ['line_id' => $line->id, 'request_id' => $line->request_id, 'accepted' => $accept, 'by_user_id' => $by->userId, 'by_owner' => $by->isOwner]);

        return $line;
    }
}
