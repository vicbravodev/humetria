<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\ApprovalChain;
use App\Modules\Expenses\Support\BusinessDays;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\RequestLock;
use App\Modules\Leave\Contracts\Absences;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The daily routine of Gastos, for every company that uses it (diseño §5.4): plan B of the chain, so a step whose manager
 * left it, is inactive or away today, or did not answer in the business days the company gives, goes to the next one up at
 * the same level, or to accounting with nobody left. Running it again changes nothing and emails nobody twice.
 */
final readonly class RouteRequests
{
    public function __construct(private Companies $companies, private ApprovalChain $chain, private Roster $roster, private Absences $absences, private ExpenseNotifier $notifier) {}

    /**
     * @return array{moved: int, ownerAlerts: int, reminders: int, overdue: int}
     */
    public function handle(): array
    {
        $done = ['moved' => 0, 'ownerAlerts' => 0, 'reminders' => 0, 'overdue' => 0];
        $companies = ExpenseRequest::query()->withoutGlobalScopes()->whereIn('status', [RequestStatus::AwaitingManager, RequestStatus::AwaitingAccounting, RequestStatus::InReview, RequestStatus::Released])
            ->distinct()->orderBy('tenant_id')->pluck('tenant_id');

        foreach ($companies as $tenantId) {
            try {
                // Each in its own company, as the system.
                Context::scope(function () use ($tenantId, &$done): void {
                    if (is_string($tenantId) && ! $this->companies->enter($tenantId)->stopped('expenses')) {
                        $done['moved'] += $this->reroute();
                    }
                }, ['user_id' => null]);
            } catch (Throwable $failure) {
                // One company's failure never keeps the others' requests from moving.
                report($failure);
            }
        }

        Log::info('expenses.requests_routed', $done);

        return $done;
    }

    /**
     * Moves each request of the current company whose step its manager cannot take today, or let run out, to the next one
     * of the chain; only the ones waiting for `$approverId`, or of `$employeeId`, when given.
     */
    public function reroute(?string $approverId = null, ?string $employeeId = null): int
    {
        $waiting = ExpenseRequest::query()->where('status', RequestStatus::AwaitingManager)
            ->when($approverId !== null, fn ($query) => $query->where('approver_employee_id', $approverId))
            ->when($employeeId !== null, fn ($query) => $query->where('employee_id', $employeeId))
            ->orderBy('step_started_on')->orderBy('id')->get(['id', 'employee_id', 'approver_employee_id', 'step_started_on']);

        if ($waiting->isEmpty()) {
            return 0;
        }

        $today = CarbonImmutable::now(config()->string('app.display_timezone'))->startOfDay();
        $days = ExpenseSetting::forCurrent()->escalation_business_days;
        $approvers = array_values(array_unique(array_filter($waiting->pluck('approver_employee_id')->all(), is_string(...))));
        $people = $this->roster->findMany($approvers);
        $away = $this->absences->absentOn($today, $approvers);
        $chains = [];
        $moved = 0;

        foreach ($waiting as $request) {
            $from = $request->approver_employee_id;

            if ($from === null) {
                continue;
            }

            // ponytail: one chain per person with a request waiting; a batch contract if a company has thousands waiting.
            $chain = $chains[$request->employee_id] ??= $this->chain->approversOf($request->employee_id);
            $gone = ! ($people[$from]->active ?? false) || in_array($from, $away, true) || ! in_array($from, $chain, true);
            $late = BusinessDays::add($request->step_started_on, $days)->toDateString() < $today->toDateString();

            if ($gone || $late) {
                $moved += $this->move($request->id, $from, $gone ? ApprovalDecision::Skipped : ApprovalDecision::Escalated, $today) ? 1 : 0;
            }
        }

        return $moved;
    }

    /**
     * Only while `$from` still has it: they may be answering it right now. The step stays at its level; whoever takes it has
     * the business days of the company from today.
     */
    private function move(string $requestId, string $from, ApprovalDecision $why, CarbonImmutable $today): bool
    {
        $request = DB::transaction(function () use ($requestId, $from, $why, $today): ?ExpenseRequest {
            RequestLock::of($requestId);
            $request = ExpenseRequest::query()->lockForUpdate()->find($requestId);

            if ($request === null || $request->status !== RequestStatus::AwaitingManager || $request->approver_employee_id !== $from) {
                return null;
            }

            ExpenseApproval::query()->create([
                'tenant_id' => $request->tenant_id,
                'request_id' => $request->id,
                'level' => $request->current_level,
                'approver_employee_id' => $from,
                'decision' => $why,
                'decided_at' => now(),
            ]);

            $next = $this->chain->nextFrom($request->employee_id, $from, $today);
            $request->update($next === null
                ? ['status' => $request->afterManagers(), 'approver_employee_id' => null, 'step_started_on' => $today->toDateString()]
                : ['approver_employee_id' => $next, 'step_started_on' => $today->toDateString()]);

            return $request;
        });

        if ($request === null) {
            return false;
        }

        Log::info('expenses.request_moved', ['request_id' => $request->id, 'employee_id' => $request->employee_id, 'from_employee_id' => $from, 'reason' => $why->value, 'approver_employee_id' => $request->approver_employee_id, 'status' => $request->status->value]);
        $this->notifier->moved($request);

        return true;
    }
}
