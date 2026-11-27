<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\ApprovalChain;
use App\Modules\Expenses\Support\Decider;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\RequestLock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The manager who has the step of a request answers it, once (diseño §5.4). Approving hands it to the next manager up until
 * its levels are done; then, or with nobody left above, it goes to accounting: an advance to have its money released, a
 * reimbursement straight to the review of its receipts. Rejecting ends it, with a reason the person reads and the logs never.
 */
final readonly class DecideAsManager
{
    public function __construct(private ApprovalChain $chain, private ExpenseNotifier $notifier) {}

    /**
     * @throws AlreadyDecided when it was answered, moved on to someone else or cancelled first; nothing changes
     * @throws ModelNotFoundException<ExpenseRequest> when it never was theirs to answer
     * @throws ValidationException a rejection without its reason
     */
    public function handle(string $requestId, bool $approve, Decider $by, ?string $reason = null): ExpenseRequest
    {
        $reason = trim($reason ?? '');

        if (! $approve && (mb_strlen($reason) < 5 || mb_strlen($reason) > 500)) {
            throw ValidationException::withMessages(['reason' => 'Explique el motivo del rechazo, entre 5 y 500 caracteres.']);
        }

        $managerId = $by->employeeId ?? throw (new ModelNotFoundException)->setModel(ExpenseRequest::class, [$requestId]);

        $level = 0;
        $request = DB::transaction(function () use ($requestId, $approve, $managerId, $reason, &$level): ExpenseRequest {
            // Theirs now, or theirs before it moved on: of those, whoever comes late is told it was answered, never a 404.
            ExpenseRequest::query()->where(fn (Builder $query) => $query
                ->where('approver_employee_id', $managerId)
                ->orWhereIn('id', ExpenseApproval::query()->select('request_id')->where('approver_employee_id', $managerId)))
                ->findOrFail($requestId, ['id']);
            RequestLock::of($requestId);
            $request = ExpenseRequest::query()->lockForUpdate()->findOrFail($requestId);

            if ($request->status !== RequestStatus::AwaitingManager || $request->approver_employee_id !== $managerId) {
                throw new AlreadyDecided;
            }

            $level = $request->current_level;
            ExpenseApproval::query()->create([
                'tenant_id' => $request->tenant_id,
                'request_id' => $request->id,
                'level' => $request->current_level,
                'approver_employee_id' => $managerId,
                'decided_by_employee_id' => $managerId,
                'decision' => $approve ? ApprovalDecision::Approved : ApprovalDecision::Rejected,
                'reason' => $approve ? null : $reason,
                'decided_at' => now(),
            ]);

            $approve ? $this->moveOn($request, $managerId) : $request->update(['status' => RequestStatus::Rejected, 'approver_employee_id' => null]);

            return $request;
        });

        Log::info($approve ? 'expenses.request_approved' : 'expenses.request_rejected', [
            'request_id' => $request->id,
            'employee_id' => $request->employee_id,
            'by_employee_id' => $managerId,
            'level' => $level,
            'status' => $request->status->value,
        ]);
        $this->notifier->moved($request);

        return $request;
    }

    /**
     * To the next manager up while levels are left and someone can take it; otherwise to accounting.
     */
    private function moveOn(ExpenseRequest $request, string $managerId): void
    {
        $today = CarbonImmutable::now(config()->string('app.display_timezone'))->startOfDay();
        $next = $request->current_level < $request->required_levels ? $this->chain->nextFrom($request->employee_id, $managerId, $today) : null;

        $request->update($next === null
            // The reimbursement of what an advance did not cover is approved: accounting already accepted its receipts.
            ? ['status' => $request->parent_request_id === null ? RequestStatus::withAccounting($request->kind) : RequestStatus::Approved, 'approver_employee_id' => null, 'step_started_on' => $today->toDateString()]
            : ['current_level' => $request->current_level + 1, 'approver_employee_id' => $next, 'step_started_on' => $today->toDateString()]);
    }
}
