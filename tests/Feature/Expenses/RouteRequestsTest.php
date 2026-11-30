<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\DecideAsManager;
use App\Modules\Expenses\Actions\RouteRequests;
use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Jobs\ExpenseNeedsOwner;
use App\Modules\Expenses\Jobs\ExpenseOverdueAlert;
use App\Modules\Expenses\Jobs\ExpenseProofReminder;
use App\Modules\Expenses\Jobs\ExpenseToAccounting;
use App\Modules\Expenses\Jobs\ExpenseToApprove;
use App\Modules\Expenses\Listeners\RerouteOnDeactivation;
use App\Modules\Expenses\Listeners\RerouteOnManagerChange;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseApproverOverride;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\Decider;
use App\Modules\Leave\Contracts\Absences;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Organization\Actions\DeactivateEmployee;
use App\Modules\Organization\Actions\SetManager;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;

mutates(RouteRequests::class);
mutates(RerouteOnDeactivation::class);
mutates(RerouteOnManagerChange::class);
mutates(Decider::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['slug' => 'autopartes']));
    $this->owner = ownerOf($this->tenant);
    $this->accountant = memberOf($this->tenant, TenantRole::Accounting);
    Queue::fake();
    // Ana, an adviser of Nuevo León: state coordinator, regional coordinator, director.
    $this->director = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->regional = Employee::factory()->reportingTo($this->director)->create();
    $this->state = Employee::factory()->reportingTo($this->regional)->create();
    $this->ana = Employee::factory()->reportingTo($this->state)->create();
    // Thursday 5 November 2026, 00:50 in Mexico City.
    $this->travelTo('2026-11-05 06:50:00');
});

/**
 * A request of Ana waiting for the state coordinator since Monday 2 November.
 *
 * @param  array<string, mixed>  $attributes
 */
function waitingExpense(array $attributes = []): ExpenseRequest
{
    return ExpenseRequest::factory()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'approver_employee_id' => test()->state->id, 'step_started_on' => '2026-11-02', ...$attributes]);
}

/**
 * @return array{moved: int, ownerAlerts: int, reminders: int, overdue: int}
 */
function routeExpenses(): array
{
    return resolve(RouteRequests::class)->handle();
}

function reloadedExpense(ExpenseRequest $request): ExpenseRequest
{
    return ExpenseRequest::query()->withoutGlobalScopes()->findOrFail($request->id);
}

it('scenario 3: the state coordinator on vacation passes it to the regional one, and the threshold takes it to the director', function (): void {
    // Tuesday 10 November, inside the state coordinator's vacations (9 to 20 November).
    $this->travelTo('2026-11-10 06:50:00');
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'approval_levels' => 1, 'threshold_cents' => 10_000_00]);
    LeaveRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->state->id]);
    $request = waitingExpense(['amount_cents' => 12_000_00, 'required_levels' => 2, 'step_started_on' => '2026-11-09']);

    expect(routeExpenses()['moved'])->toBe(1);

    $request = reloadedExpense($request);
    expect($request->only(['status', 'current_level', 'approver_employee_id']))->toBe(['status' => RequestStatus::AwaitingManager, 'current_level' => 1, 'approver_employee_id' => $this->regional->id])
        ->and($request->step_started_on->toDateString())->toBe('2026-11-10')
        ->and(ExpenseApproval::query()->sole()->only(['level', 'approver_employee_id', 'decided_by_employee_id', 'decided_by_user_id', 'decision']))->toBe([
            'level' => 1, 'approver_employee_id' => $this->state->id, 'decided_by_employee_id' => null, 'decided_by_user_id' => null, 'decision' => ApprovalDecision::Skipped,
        ]);
    Queue::assertPushed(ExpenseToApprove::class, fn (ExpenseToApprove $job): bool => $job->requestId === $request->id && $job->managerId === $this->regional->id);

    resolve(DecideAsManager::class)->handle($request->id, true, Decider::manager($this->regional->id));
    expect(reloadedExpense($request)->only(['current_level', 'approver_employee_id']))->toBe(['current_level' => 2, 'approver_employee_id' => $this->director->id]);

    resolve(DecideAsManager::class)->handle($request->id, true, Decider::manager($this->director->id));
    expect(reloadedExpense($request)->status)->toBe(RequestStatus::AwaitingAccounting);
});

it('skips an approver who is no longer active', function (): void {
    $this->state->forceFill(['deactivated_at' => now(), 'terminated_on' => '2026-11-04'])->save();
    $request = waitingExpense(['step_started_on' => '2026-11-04']);

    routeExpenses();

    expect(reloadedExpense($request)->approver_employee_id)->toBe($this->regional->id)
        ->and(ExpenseApproval::query()->sole()->decision)->toBe(ApprovalDecision::Skipped);
});

it('moves up a step nobody answered in three business days, not before', function (): void {
    $request = waitingExpense();

    // Thursday: Tuesday, Wednesday and Thursday are the three days the coordinator has.
    expect(routeExpenses()['moved'])->toBe(0)
        ->and(reloadedExpense($request)->approver_employee_id)->toBe($this->state->id);

    $this->travelTo('2026-11-06 06:50:00');
    expect(routeExpenses()['moved'])->toBe(1);

    $request = reloadedExpense($request);
    expect($request->only(['current_level', 'approver_employee_id']))->toBe(['current_level' => 1, 'approver_employee_id' => $this->regional->id])
        ->and($request->step_started_on->toDateString())->toBe('2026-11-06')
        ->and(ExpenseApproval::query()->sole()->only(['level', 'approver_employee_id', 'decision']))->toBe(['level' => 1, 'approver_employee_id' => $this->state->id, 'decision' => ApprovalDecision::Escalated]);

    // The regional one has three business days of their own: running it again changes nothing.
    expect(routeExpenses()['moved'])->toBe(0)
        ->and(ExpenseApproval::query()->count())->toBe(1);
    Queue::assertPushed(ExpenseToApprove::class, 1);
});

it('counts the business days the company gives and skips the weekend', function (): void {
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'escalation_business_days' => 1]);
    // Friday 6 November: Monday 9 is its one business day.
    $request = waitingExpense(['step_started_on' => '2026-11-06']);

    $this->travelTo('2026-11-09 06:50:00');
    expect(routeExpenses()['moved'])->toBe(0);

    $this->travelTo('2026-11-10 06:50:00');
    expect(routeExpenses()['moved'])->toBe(1)
        ->and(reloadedExpense($request)->approver_employee_id)->toBe($this->regional->id);
});

it('takes it to accounting when nobody is left above, as a manager approving it would', function (RequestKind $kind, bool $shortfall, RequestStatus $lands): void {
    $this->travelTo('2026-11-06 06:50:00');
    $parent = $shortfall ? ExpenseRequest::factory()->status(RequestStatus::Settled)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]) : null;
    $request = waitingExpense(['kind' => $kind, 'approver_employee_id' => $this->director->id, 'parent_request_id' => $parent?->id]);

    routeExpenses();

    $request = reloadedExpense($request);
    expect($request->only(['status', 'approver_employee_id']))->toBe(['status' => $lands, 'approver_employee_id' => null])
        ->and($request->step_started_on->toDateString())->toBe('2026-11-06');
    $lands === RequestStatus::Approved
        ? Queue::assertNotPushed(ExpenseToAccounting::class)
        : Queue::assertPushed(ExpenseToAccounting::class, fn (ExpenseToAccounting $job): bool => $job->requestId === $request->id && $job->status === $lands);
})->with([
    'an advance, to be released' => [RequestKind::Advance, false, RequestStatus::AwaitingAccounting],
    'a reimbursement, to be reviewed' => [RequestKind::Reimbursement, false, RequestStatus::InReview],
    'what an advance did not cover, approved' => [RequestKind::Reimbursement, true, RequestStatus::Approved],
]);

it('leaves a step that is in time, and with whoever is present and active', function (): void {
    $request = waitingExpense(['step_started_on' => '2026-11-04']);

    expect(routeExpenses()['moved'])->toBe(0)
        ->and(reloadedExpense($request)->approver_employee_id)->toBe($this->state->id)
        ->and(ExpenseApproval::query()->count())->toBe(0);
});

it('moves no step its manager answered while the routine was deciding, and skips nobody', function (): void {
    $this->travelTo('2026-11-06 06:50:00');
    $request = waitingExpense();
    // The state coordinator approves it right after the routine read what waits, before it moves it.
    $this->app->instance(Absences::class, new class(resolve(Absences::class), $request->id, $this->state->id) implements Absences
    {
        private bool $answered = false;

        public function __construct(private readonly Absences $real, private readonly string $requestId, private readonly string $managerId) {}

        public function absentOn(CarbonImmutable $day, array $employeeIds): array
        {
            if (! $this->answered) {
                $this->answered = true;
                resolve(DecideAsManager::class)->handle($this->requestId, true, Decider::manager($this->managerId));
            }

            return $this->real->absentOn($day, $employeeIds);
        }

        public function between(CarbonImmutable $from, CarbonImmutable $to, array $employeeIds): array
        {
            return $this->real->between($from, $to, $employeeIds);
        }

        public function holidaysBetween(CarbonImmutable $from, CarbonImmutable $to): array
        {
            return $this->real->holidaysBetween($from, $to);
        }
    });

    expect(resolve(RouteRequests::class)->reroute())->toBe(0)
        ->and(ExpenseApproval::query()->sole()->only(['approver_employee_id', 'decision']))->toBe(['approver_employee_id' => $this->state->id, 'decision' => ApprovalDecision::Approved]);
});

it('does not touch a company without Gastos', function (): void {
    $request = waitingExpense();
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));
    $this->travelTo('2026-11-06 06:50:00');

    expect(routeExpenses()['moved'])->toBe(0)
        ->and(reloadedExpense($request)->approver_employee_id)->toBe($this->state->id);
});

it('keeps routing in the other companies when one fails', function (): void {
    Exceptions::fake();
    $this->travelTo('2026-11-06 06:50:00');
    $failing = Tenant::factory()->create();
    $broken = ExpenseRequest::factory()->create(['tenant_id' => $failing->id, 'step_started_on' => '2026-11-02']);
    $mine = waitingExpense();
    $real = resolve(Absences::class);
    $this->app->instance(Absences::class, new readonly class($real, $failing->id) implements Absences
    {
        public function __construct(private Absences $real, private string $failingTenantId) {}

        public function absentOn(CarbonImmutable $day, array $employeeIds): array
        {
            return resolve(CurrentTenant::class)->id() === $this->failingTenantId ? throw new RuntimeException('Broken company.') : $this->real->absentOn($day, $employeeIds);
        }

        public function between(CarbonImmutable $from, CarbonImmutable $to, array $employeeIds): array
        {
            return $this->real->between($from, $to, $employeeIds);
        }

        public function holidaysBetween(CarbonImmutable $from, CarbonImmutable $to): array
        {
            return $this->real->holidaysBetween($from, $to);
        }
    });

    expect(routeExpenses()['moved'])->toBe(1)
        ->and(reloadedExpense($mine)->approver_employee_id)->toBe($this->regional->id)
        ->and(reloadedExpense($broken)->approver_employee_id)->toBe($broken->approver_employee_id);
    Exceptions::assertReported(fn (RuntimeException $failure): bool => $failure->getMessage() === 'Broken company.');
});

it('gives what waited for a manager to whoever answers for the person once their manager changes', function (): void {
    $request = waitingExpense(['step_started_on' => '2026-11-04']);
    $newBoss = Employee::factory()->reportingTo($this->regional)->create();

    resolve(SetManager::class)->handle($this->ana, $newBoss->id);

    expect(reloadedExpense($request)->approver_employee_id)->toBe($newBoss->id)
        ->and(ExpenseApproval::query()->sole()->only(['approver_employee_id', 'decision']))->toBe(['approver_employee_id' => $this->state->id, 'decision' => ApprovalDecision::Skipped]);
    Queue::assertPushed(ExpenseToApprove::class, fn (ExpenseToApprove $job): bool => $job->managerId === $newBoss->id);
});

it('gives what waited for a person who leaves to the next manager up right away', function (): void {
    // Ana's expenses are approved by someone the reporting line does not show.
    $approver = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    ExpenseApproverOverride::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'approver_employee_id' => $approver->id]);
    $request = waitingExpense(['approver_employee_id' => $approver->id, 'step_started_on' => '2026-11-04']);

    resolve(DeactivateEmployee::class)->handle($approver);

    expect(reloadedExpense($request)->approver_employee_id)->toBe($this->regional->id);
});

/**
 * An advance of Ana whose money was given and is to be proven by `$dueOn`.
 */
function releasedExpense(string $dueOn): ExpenseRequest
{
    return ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'proof_due_on' => $dueOn]);
}

it('tells the owner, once, only when what waits for accounting is late, even when only they can decide it', function (RequestStatus $status): void {
    // The only person of accounting asked for it: the owner already got the accounting mail as its fallback.
    $this->ana->update(['email' => $this->accountant->email]);
    $request = ExpenseRequest::factory()->status($status)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'step_started_on' => '2026-11-05']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id])->id]);

    // Arrived Thursday 5: Friday 6, Monday 9 and Tuesday 10 are its three business days.
    foreach (['2026-11-05', '2026-11-06', '2026-11-10'] as $day) {
        $this->travelTo("{$day} 06:50:00");
        expect(routeExpenses()['ownerAlerts'])->toBe(0);
    }
    Queue::assertNotPushed(ExpenseNeedsOwner::class);

    $this->travelTo('2026-11-11 06:50:00');
    expect(routeExpenses()['ownerAlerts'])->toBe(1)
        ->and(reloadedExpense($request)->owner_alerted_at?->toDateTimeString())->toBe('2026-11-11 06:50:00')
        ->and(routeExpenses()['ownerAlerts'])->toBe(0);
    Queue::assertPushed(ExpenseNeedsOwner::class, fn (ExpenseNeedsOwner $job): bool => $job->requestId === $request->id && $job->status === $status && $job->userId === $this->owner->id);
    Queue::assertPushed(ExpenseNeedsOwner::class, 1);
})->with([RequestStatus::AwaitingAccounting, RequestStatus::InReview]);

it('tells the owner once accounting let the business days run out, not before', function (): void {
    $request = ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'step_started_on' => '2026-11-02']);

    expect(routeExpenses()['ownerAlerts'])->toBe(0);

    $this->travelTo('2026-11-06 06:50:00');
    expect(routeExpenses()['ownerAlerts'])->toBe(1)
        ->and(routeExpenses()['ownerAlerts'])->toBe(0);
    Queue::assertPushed(ExpenseNeedsOwner::class, fn (ExpenseNeedsOwner $job): bool => $job->requestId === $request->id && $job->userId === $this->owner->id);
});

it('does not tell the owner of a review that waits for the person to replace a rejected receipt', function (LineStatus $other, int $alerts): void {
    $this->travelTo('2026-11-06 06:50:00');
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'step_started_on' => '2026-11-02']);
    $category = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $category->id, 'status' => LineStatus::Rejected, 'rejection_reason' => 'La foto no se lee.']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $category->id, 'status' => $other]);

    expect(routeExpenses()['ownerAlerts'])->toBe($alerts);
})->with([
    'nothing left for accounting' => [LineStatus::Accepted, 0],
    'a receipt still to review' => [LineStatus::Pending, 1],
]);

it('does not tell the owner of what they asked for themself', function (): void {
    $this->travelTo('2026-11-06 06:50:00');
    $this->ana->update(['email' => $this->owner->email]);
    ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'step_started_on' => '2026-11-02']);

    expect(routeExpenses()['ownerAlerts'])->toBe(0);
    Queue::assertNotPushed(ExpenseNeedsOwner::class);
});

it('reminds the person once, exactly three business days before their proof is due', function (): void {
    // Due on Tuesday 10 November: Friday 6, Monday 9 and Tuesday 10 are its last three business days.
    $request = releasedExpense('2026-11-10');

    $this->travelTo('2026-11-04 06:50:00');
    expect(routeExpenses()['reminders'])->toBe(0);

    $this->travelTo('2026-11-05 06:50:00');
    expect(routeExpenses()['reminders'])->toBe(1)
        ->and(routeExpenses()['reminders'])->toBe(0)
        ->and(reloadedExpense($request)->proof_reminded_at?->toDateTimeString())->toBe('2026-11-05 06:50:00');
    Queue::assertPushed(ExpenseProofReminder::class, fn (ExpenseProofReminder $job): bool => $job->requestId === $request->id && ! $job->overdue);
    Queue::assertPushed(ExpenseProofReminder::class, 1);
});

it('scenario 4: an advance not proven by its day is overdue the next one, and its person and accounting are told once', function (): void {
    $request = releasedExpense('2026-11-05');

    expect(routeExpenses()['overdue'])->toBe(0);

    $this->travelTo('2026-11-06 06:50:00');
    expect(routeExpenses()['overdue'])->toBe(1)
        ->and(routeExpenses()['overdue'])->toBe(0)
        ->and(reloadedExpense($request)->overdue_at?->toDateTimeString())->toBe('2026-11-06 06:50:00');
    Queue::assertPushed(ExpenseProofReminder::class, fn (ExpenseProofReminder $job): bool => $job->requestId === $request->id && $job->overdue);
    Queue::assertPushed(ExpenseOverdueAlert::class, fn (ExpenseOverdueAlert $job): bool => $job->requestId === $request->id && $job->userId === $this->accountant->id);
    Queue::assertPushed(ExpenseOverdueAlert::class, 1);

    $this->actingAs($this->accountant)->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => 'overdue']))
        ->assertInertia(fn ($page) => $page->where('counts.overdue', 1)->where('requests.data.0.id', $request->id));
});

it('does not mark overdue an advance whose proof was sent, nor one waiting for what was left over', function (RequestStatus $status): void {
    $this->travelTo('2026-11-30 06:50:00');
    $request = ExpenseRequest::factory()->status($status)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'released_cents' => 4_200_00, 'released_at' => '2026-11-05 18:00:00', 'proof_due_on' => '2026-11-25', 'step_started_on' => '2026-11-30']);

    expect(routeExpenses()['overdue'])->toBe(0)
        ->and(reloadedExpense($request)->overdue_at)->toBeNull();
})->with([RequestStatus::InReview, RequestStatus::Approved]);

// Final ruling #2: an advance whose proof was sent but waits on the person (a receipt rejected, none left to review) past its
// day is overdue too, as one never proven.
it('marks overdue an advance in review past its day that waits on the person: a receipt rejected and none left to review', function (array $lines, bool $overdue): void {
    $this->travelTo('2026-11-30 06:50:00');
    $request = ExpenseRequest::factory()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'released_cents' => 4_200_00, 'released_at' => '2026-11-05 18:00:00', 'proof_due_on' => '2026-11-25', 'step_started_on' => '2026-11-26']);

    foreach ($lines as $status) {
        ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'status' => $status, 'rejection_reason' => $status === LineStatus::Rejected ? 'La foto no se lee.' : null]);
    }

    expect(routeExpenses()['overdue'])->toBe($overdue ? 1 : 0)
        ->and(routeExpenses()['overdue'])->toBe(0)
        ->and(reloadedExpense($request)->overdue_at !== null)->toBe($overdue);
    Queue::assertPushed(ExpenseProofReminder::class, $overdue ? 1 : 0);
    Queue::assertPushed(ExpenseOverdueAlert::class, $overdue ? 1 : 0);
})->with([
    'a receipt rejected, the rest accepted' => [[LineStatus::Rejected, LineStatus::Accepted], true],
    'a receipt rejected and one left to review' => [[LineStatus::Rejected, LineStatus::Pending], false],
    'all left to review' => [[LineStatus::Pending], false],
]);

it('runs as a command and reports what it did', function (): void {
    $this->travelTo('2026-11-06 06:50:00');
    waitingExpense();

    $this->artisan('expenses:route-requests')->expectsOutput('Solicitudes movidas: 1, avisos al dueño: 0, recordatorios: 0, vencidas: 0')->assertSuccessful();
});
