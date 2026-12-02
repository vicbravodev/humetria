<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Jobs\ExpenseNeedsOwner;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\ApprovalChain;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\RequestLock;
use App\Modules\Leave\Contracts\Absences;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Data\MemberSummary;
use App\Support\BusinessDays;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The daily routine of Gastos, for every company that uses it (diseño §5.4 and §5.6): plan B of the chain, so a step whose
 * manager left it, is inactive or away today, or did not answer in the business days the company gives, goes to the next
 * one up at the same level, or to accounting with nobody left; the owner is told of what waited for accounting past those
 * days; the person is reminded three business days before the proof of their advance is
 * due, and an advance not proven by its day is overdue. Running it again changes nothing and emails nobody twice.
 */
final readonly class RouteRequests
{
    /** The business days before its day that the person is reminded of the proof of their advance. */
    private const int REMIND_BUSINESS_DAYS = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private Companies $companies, private ApprovalChain $chain, private Roster $roster, private Absences $absences, private Members $members, private ExpenseNotifier $notifier) {}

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
                        $today = CarbonImmutable::now(config()->string('app.display_timezone'))->startOfDay();
                        $done['moved'] += $this->reroute();
                        $done['ownerAlerts'] += $this->alertOwner($today);
                        $done['reminders'] += $this->remind($today);
                        $done['overdue'] += $this->markOverdue($today);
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

            // Never null: the database keeps no request waiting for a manager without one (expense_requests_manager_has_it).
            // The check only narrows the type, and no test can reach it.
            if ($from === null) {
                continue; // @pest-mutate-ignore: ContinueToBreak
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
     * Tells the owner, once, of each request that waits for accounting past the business days of the company; a review
     * counts as late only while it has a receipt left for accounting to look at. With nobody of accounting able to decide
     * (the person who asked never decides their own), the owner already got the accounting mail when it arrived: that alone
     * is no alert. Never of what the owner asked for.
     */
    private function alertOwner(CarbonImmutable $today): int
    {
        $waiting = ExpenseRequest::query()->whereIn('status', [RequestStatus::AwaitingAccounting, RequestStatus::InReview])->whereNull('owner_alerted_at')->get(['id', 'tenant_id', 'employee_id', 'status', 'step_started_on']);
        $owner = $waiting->isEmpty() ? null : array_find($this->members->all(), fn (MemberSummary $member): bool => $member->role->key === 'owner');

        if ($owner === null) {
            return 0;
        }

        $days = ExpenseSetting::forCurrent()->escalation_business_days;
        $holders = $this->members->holding('approve-expenses-accounting');
        // A review with no receipt left to look at waits for the person to replace a rejected one, not for accounting.
        $toReview = ExpenseLine::query()->whereIn('request_id', $waiting->pluck('id'))->where('phase', LinePhase::Actual)->where('status', LineStatus::Pending)->distinct()->pluck('request_id')->all();
        $people = $this->roster->findMany(array_values(array_unique($waiting->map(fn (ExpenseRequest $request): string => $request->employee_id)->all())));
        $alerted = 0;

        foreach ($waiting as $request) {
            $email = $people[$request->employee_id]->email ?? null;
            $nobody = ! array_any(ExpenseNotifier::accountants($holders, $email), fn (MemberSummary $member): bool => $member->role->key !== 'owner');
            $late = ($request->status === RequestStatus::AwaitingAccounting || in_array($request->id, $toReview, true))
                && BusinessDays::add($request->step_started_on, $days)->toDateString() < $today->toDateString();

            if (mb_strtolower($email ?? '') === mb_strtolower($owner->email) || ! $late) {
                continue;
            }

            // Only while it still waits for accounting and nobody told the owner: someone may be deciding it right now.
            if (ExpenseRequest::query()->whereKey($request->id)->where('status', $request->status)->whereNull('owner_alerted_at')->update(['owner_alerted_at' => now()]) === 1) {
                Log::info('expenses.owner_alerted', ['request_id' => $request->id, 'status' => $request->status->value, 'nobody' => $nobody]);
                ExpenseNeedsOwner::dispatch($request->tenant_id, $request->id, $request->status, $owner->userId);
                $alerted++;
            }
        }

        return $alerted;
    }

    /** Reminds once each person whose advance is to be proven within the next three business days. */
    private function remind(CarbonImmutable $today): int
    {
        $reminded = 0;
        $due = ExpenseRequest::query()->where('status', RequestStatus::Released)->whereNull('proof_reminded_at')
            ->whereBetween('proof_due_on', [$today->toDateString(), BusinessDays::add($today, self::REMIND_BUSINESS_DAYS)->toDateString()])->get(['id', 'tenant_id', 'employee_id']);

        foreach ($due as $advance) {
            if (ExpenseRequest::query()->whereKey($advance->id)->where('status', RequestStatus::Released)->whereNull('proof_reminded_at')->update(['proof_reminded_at' => now()]) === 1) {
                Log::info('expenses.proof_reminded', ['request_id' => $advance->id, 'employee_id' => $advance->employee_id]);
                $this->notifier->proofDueSoon($advance);
                $reminded++;
            }
        }

        return $reminded;
    }

    /**
     * An advance still not proven the day after its proof was due is overdue: its person and accounting are told, once. So is
     * one whose proof was sent but waits on the person, a receipt rejected and none left to review (final ruling #2). One
     * whose proof accounting is reviewing, or waiting for what was left over, is not.
     */
    private function markOverdue(CarbonImmutable $today): int
    {
        $overdue = 0;
        $late = self::unproven(ExpenseRequest::query()->where('proof_due_on', '<', $today->toDateString()))->get(['id', 'tenant_id', 'employee_id']);

        foreach ($late as $advance) {
            if (self::unproven(ExpenseRequest::query()->whereKey($advance->id))->update(['overdue_at' => now()]) === 1) {
                Log::info('expenses.advance_overdue', ['request_id' => $advance->id, 'employee_id' => $advance->employee_id]);
                $this->notifier->overdue($advance);
                $overdue++;
            }
        }

        return $overdue;
    }

    /**
     * Not overdue yet and not proven: released, or in review waiting on the person.
     *
     * @param  Builder<ExpenseRequest>  $requests
     * @return Builder<ExpenseRequest>
     */
    private static function unproven(Builder $requests): Builder
    {
        return $requests->whereNull('overdue_at')->where(fn (Builder $query) => $query->where('status', RequestStatus::Released)
            ->orWhere(fn (Builder $review) => ExpenseRequest::waitingOnThePerson($review->where('status', RequestStatus::InReview))));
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
        $this->notifier->moved($request, overnight: true);

        return true;
    }
}
