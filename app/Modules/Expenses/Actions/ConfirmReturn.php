<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Actions\RecordAudit;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\RequestKind;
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
 * Accounting, or the owner in its place, confirms that the person returned what was left over of their advance (diseño
 * §5.1): what is returned is recorded and the advance is settled. The platform moves no money; the audit trail keeps who
 * confirmed it.
 */
final readonly class ConfirmReturn
{
    public function __construct(private AccountingStep $step, private RecordAudit $audit, private ExpenseNotifier $notifier) {}

    /**
     * @throws ModelNotFoundException<ExpenseRequest>
     * @throws AuthorizationException when whoever decides asked for it
     * @throws ValidationException when it is a reimbursement
     * @throws AlreadyDecided when it does not wait for a return, or it was confirmed first
     */
    public function handle(string $requestId, Decider $by): ExpenseRequest
    {
        $request = DB::transaction(function () use ($requestId, $by): ExpenseRequest {
            $request = $this->step->hold($requestId, $by, RequestStatus::Approved);

            if ($request->kind !== RequestKind::Advance) {
                throw ValidationException::withMessages(['request' => 'Un reembolso no se devuelve: márcalo como pagado.']);
            }

            $request->update(['status' => RequestStatus::Settled, 'settled_at' => now(), 'settled_by' => SettledBy::Returned, 'returned_cents' => ProofClosing::owed($request)]);
            $this->audit->handle($by->isOwner ? 'expenses.decided_by_owner' : 'expenses.return_confirmed', $request, [
                'employee_id' => $request->employee_id,
                'returned_cents' => $request->returned_cents,
                ...($by->isOwner ? ['returned' => true, ...$this->step->own($request, $by)] : []),
            ]);

            return $request;
        });

        Log::info('expenses.return_confirmed', ['request_id' => $request->id, 'employee_id' => $request->employee_id, 'returned_cents' => $request->returned_cents, 'by_user_id' => $by->userId, 'by_owner' => $by->isOwner]);
        $this->notifier->moved($request);

        return $request;
    }
}
