<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Actions\RecordAudit;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\OverdueResolution;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SettledBy;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\AccountingStep;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\ProofClosing;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Accounting, or the owner in its place, records what was done about an advance not proven by its day (diseño §5.6), never
 * sent or waiting on the person with a receipt rejected and none left to review (final ruling #2): what
 * was not proven was returned (and that is recorded), deducted from the payroll or taken as income of the person. The
 * advance is settled; the platform moves no money and the audit trail keeps who decided.
 */
final readonly class ResolveOverdue
{
    public function __construct(private AccountingStep $step, private RecordAudit $audit, private ExpenseNotifier $notifier) {}

    /**
     * @throws ModelNotFoundException<ExpenseRequest>
     * @throws AuthorizationException when whoever decides asked for it
     * @throws ValidationException when it is not overdue yet
     * @throws AlreadyDecided when its proof was sent or it was resolved first
     */
    public function handle(string $requestId, OverdueResolution $how, Decider $by): ExpenseRequest
    {
        $request = DB::transaction(function () use ($requestId, $how, $by): ExpenseRequest {
            $request = $this->step->hold($requestId, $by, RequestStatus::Released, RequestStatus::InReview);

            if (! $request->isOverdue()) {
                // A review accounting has something to look at again is no longer overdue: someone moved it on first.
                throw $request->status === RequestStatus::InReview ? new AlreadyDecided : ValidationException::withMessages(['request' => 'Este anticipo todavía está en plazo para comprobarse.']);
            }

            $request->update([
                'status' => RequestStatus::Settled,
                'settled_at' => now(),
                'settled_by' => SettledBy::Overdue,
                'overdue_resolution' => $how,
                'returned_cents' => $how === OverdueResolution::Returned ? ProofClosing::owed($request) : null,
            ]);
            $this->audit->handle($by->isOwner ? 'expenses.decided_by_owner' : 'expenses.overdue_resolved', $request, [
                'employee_id' => $request->employee_id,
                'resolution' => $how->value,
                'released_cents' => $request->released_cents,
                'returned_cents' => $request->returned_cents,
                ...$this->step->own($request, $by),
            ]);

            return $request;
        });

        Log::info('expenses.overdue_resolved', ['request_id' => $request->id, 'employee_id' => $request->employee_id, 'resolution' => $how->value, 'by_user_id' => $by->userId, 'by_owner' => $by->isOwner]);
        $this->notifier->moved($request);

        return $request;
    }
}
