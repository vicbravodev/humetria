<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Actions\RecordAudit;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Support\AccountingStep;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Expenses\Support\ProofClosing;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Accounting, or the owner in its place, accepts a receipt over the cap of its policy for the cap (decided by Victor,
 * 2026-11-28): the difference is the person's, and what counts of it from then on (the proof of an advance, what is owed,
 * the shortfall, what is paid of a reimbursement, the dashboard, the CSV and Humi) is the cap. The cap is the one of the
 * person's policy now, the lower of its category's and, without an invoice, the one without invoice; a policy that turned
 * it off, a receipt not over its cap or without one is refused. Like any acceptance, the last one closes the review.
 */
final readonly class AcceptUpToCap
{
    public function __construct(private AccountingStep $step, private ProofClosing $closing, private RecordAudit $audit, private PolicyResolver $policies) {}

    /**
     * @throws ModelNotFoundException<ExpenseLine> when the company has no such receipt
     * @throws AuthorizationException when whoever decides asked for it
     * @throws ValidationException when it may not be accepted up to its cap
     * @throws AlreadyDecided when it was reviewed first, or the request is no longer in review
     */
    public function handle(string $lineId, Decider $by): ExpenseLine
    {
        $requestId = ExpenseLine::query()->where('phase', LinePhase::Actual)->findOrFail($lineId, ['request_id'])->request_id;

        $line = DB::transaction(function () use ($requestId, $lineId, $by): ExpenseLine {
            $request = $this->step->hold($requestId, $by, RequestStatus::InReview);
            $line = ExpenseLine::query()->findOrFail($lineId);

            if ($line->status !== LineStatus::Pending) {
                throw new AlreadyDecided;
            }

            $terms = $this->policies->for([$request->employee_id])[$request->employee_id] ?? new PolicyTerms;
            $cap = $terms->upToCap($line->category_id, $line->cfdi_uuid !== null, $line->amount_cents)
                ?? throw ValidationException::withMessages(['line' => 'Este comprobante no se puede aceptar hasta el tope: no se pasa de su tope o su política no lo permite.']);

            $line->update(['status' => LineStatus::Accepted, 'accepted_cents' => $cap, 'reviewed_at' => now()]);
            $this->audit->handle($by->isOwner ? 'expenses.decided_by_owner' : 'expenses.receipt_accepted', $request, [
                'employee_id' => $request->employee_id,
                'line_id' => $line->id,
                'amount_cents' => $line->amount_cents,
                'accepted_cents' => $cap,
                'partial' => true,
                ...($by->isOwner ? ['accepted' => true, ...$this->step->own($request, $by)] : []),
            ]);

            $this->closing->closeIfDone($request);

            return $line;
        });

        Log::info('expenses.receipt_reviewed', ['line_id' => $line->id, 'request_id' => $line->request_id, 'accepted' => true, 'partial' => true, 'accepted_cents' => $line->accepted_cents, 'by_user_id' => $by->userId, 'by_owner' => $by->isOwner]);

        return $line;
    }
}
