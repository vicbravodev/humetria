<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Jobs\ExpenseToAccounting;
use App\Modules\Expenses\Jobs\ExpenseToApprove;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\RequestOpener;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

mutates(RequestOpener::class);

// Opening a request, apart from its lines (diseño §5.1): who has it first, the levels of the company frozen for its total,
// and who is told once it is saved.

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create());
    Queue::fake();
    $office = WorkCenter::factory()->for($this->tenant)->create();
    $this->boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $office->id]);
    $this->ana = Employee::factory()->reportingTo($this->boss)->create(['work_center_id' => $office->id]);
    $this->alone = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $office->id]);
});

function openExpenseRequest(Employee $person, RequestKind $kind = RequestKind::Advance, int $amount = 4_200_00, ?string $projectId = null): ExpenseRequest
{
    return resolve(RequestOpener::class)->open(
        kind: $kind,
        employeeId: $person->id,
        reason: "  Visita a la planta de Monterrey \n",
        projectId: $projectId,
        startsOn: CarbonImmutable::parse('2026-11-09'),
        endsOn: CarbonImmutable::parse('2026-11-11'),
        amountCents: $amount,
        today: CarbonImmutable::parse('2026-11-02'),
    );
}

it('opens the request with the first manager of the chain, for its total, from today', function (): void {
    $project = ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id]);

    $request = openExpenseRequest($this->ana, projectId: $project->id)->fresh();

    expect($request?->only(['tenant_id', 'employee_id', 'reason', 'project_id', 'amount_cents', 'required_levels', 'current_level', 'approver_employee_id']))->toBe([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $this->ana->id,
        'reason' => 'Visita a la planta de Monterrey',
        'project_id' => $project->id,
        'amount_cents' => 4_200_00,
        'required_levels' => 1,
        'current_level' => 1,
        'approver_employee_id' => $this->boss->id,
    ])
        ->and($request?->kind)->toBe(RequestKind::Advance)
        ->and($request?->status)->toBe(RequestStatus::AwaitingManager)
        ->and($request?->starts_on->toDateString())->toBe('2026-11-09')
        ->and($request?->ends_on->toDateString())->toBe('2026-11-11')
        ->and($request?->step_started_on->toDateString())->toBe('2026-11-02');
});

it('gives the request to accounting when nobody of the chain can take it', function (RequestKind $kind, RequestStatus $status): void {
    $request = openExpenseRequest($this->alone, $kind);

    expect($request->status)->toBe($status)->and($request->approver_employee_id)->toBeNull();
})->with([
    'an advance, to be released' => [RequestKind::Advance, RequestStatus::AwaitingAccounting],
    'a reimbursement, to be reviewed' => [RequestKind::Reimbursement, RequestStatus::InReview],
]);

it('freezes the levels of the company for the total, one more only above the threshold', function (int $amount, int $levels): void {
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'approval_levels' => 2, 'threshold_cents' => 4_200_00]);

    expect(openExpenseRequest($this->ana, amount: $amount)->required_levels)->toBe($levels);
})->with([
    'the total equal to the threshold' => [4_200_00, 2],
    'one cent above it' => [4_200_01, 3],
]);

it('tells nobody while it opens: only once it is announced', function (): void {
    openExpenseRequest($this->ana);

    Queue::assertNothingPushed();
});

it('announces the request opened: whoever has it is told, and it writes no log line of its own', function (): void {
    Log::spy();
    $request = openExpenseRequest($this->ana);

    resolve(RequestOpener::class)->announce($request);

    Log::shouldNotHaveReceived('info');
    Queue::assertPushed(ExpenseToApprove::class, fn (ExpenseToApprove $job): bool => $job->requestId === $request->id && $job->managerId === $this->boss->id);
});

it('announces to accounting a request it has', function (): void {
    $accountant = memberOf($this->tenant, TenantRole::Accounting);
    $request = openExpenseRequest($this->alone, RequestKind::Reimbursement);

    resolve(RequestOpener::class)->announce($request);

    Queue::assertPushed(ExpenseToAccounting::class, fn (ExpenseToAccounting $job): bool => $job->requestId === $request->id && $job->userId === $accountant->id && $job->status === RequestStatus::InReview);
});
