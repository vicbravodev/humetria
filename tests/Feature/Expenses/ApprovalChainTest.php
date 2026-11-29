<?php

declare(strict_types=1);

use App\Modules\Expenses\Models\ExpenseApproverOverride;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\ApprovalChain;
use App\Modules\Expenses\Support\ApprovalPlan;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Organization\Contracts\ReportingLines;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;

mutates(ApprovalChain::class);
mutates(ApprovalPlan::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create());
    // Ana reports to the state manager, who reports to the regional one, who reports to the director.
    $this->director = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->regional = Employee::factory()->reportingTo($this->director)->create();
    $this->state = Employee::factory()->reportingTo($this->regional)->create();
    $this->ana = Employee::factory()->reportingTo($this->state)->create();
    // Tuesday 10 November 2026, inside the vacations of the factory (9 to 20 November).
    $this->today = CarbonImmutable::parse('2026-11-10');
});

function approvalChain(): ApprovalChain
{
    return resolve(ApprovalChain::class);
}

function onVacation(Employee $person): void
{
    LeaveRequest::factory()->approved()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id]);
}

it('follows the reporting line with the levels of the company', function (): void {
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'approval_levels' => 2]);

    $plan = approvalChain()->for($this->ana->id, 500_00);

    expect($plan->levels)->toBe(2)
        ->and($plan->approvers)->toBe([$this->state->id, $this->regional->id, $this->director->id]);
});

it('threshold_equal_amount_adds_no_level and one_cent_above_adds_one', function (int $amountCents, int $levels): void {
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'approval_levels' => 1, 'threshold_cents' => 10_000_00]);

    expect(approvalChain()->for($this->ana->id, $amountCents)->levels)->toBe($levels);
})->with([
    'below' => [9_999_99, 1],
    'equal' => [10_000_00, 1],
    'one cent above' => [10_000_01, 2],
]);

it('adds no level without a threshold, whatever the amount, and uses the defaults when the company never saved them', function (): void {
    expect(approvalChain()->for($this->ana->id, 999_999_999_00)->levels)->toBe(1);
});

it('override_replaces_first_level_only', function (): void {
    $controller = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    ExpenseApproverOverride::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'approver_employee_id' => $controller->id]);

    expect(approvalChain()->for($this->ana->id, 100_00)->approvers)->toBe([$controller->id, $this->regional->id, $this->director->id])
        // The override of another person changes nothing for the state manager.
        ->and(approvalChain()->for($this->state->id, 100_00)->approvers)->toBe([$this->regional->id, $this->director->id]);
});

it('gives the override as the only approver of who has no manager', function (): void {
    ExpenseApproverOverride::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->director->id, 'approver_employee_id' => $this->state->id]);

    expect(approvalChain()->for($this->director->id, 100_00)->approvers)->toBe([$this->state->id]);
});

it('does not repeat an approver when the override is already higher in the chain', function (): void {
    ExpenseApproverOverride::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'approver_employee_id' => $this->director->id]);

    expect(approvalChain()->for($this->ana->id, 100_00)->approvers)->toBe([$this->director->id, $this->regional->id]);
});

it('requester_never_approves_self, nor twice when the chain loops', function (): void {
    // A chain already broken in the data: back to Ana and around again.
    $this->mock(ReportingLines::class)->shouldReceive('chainOf')->with($this->ana->id)
        ->andReturn([$this->state->id, $this->ana->id, $this->regional->id, $this->state->id]);

    expect(approvalChain()->for($this->ana->id, 100_00)->approvers)->toBe([$this->state->id, $this->regional->id])
        ->and(approvalChain()->nextFrom($this->ana->id, $this->regional->id, $this->today))->toBeNull();
});

it('starts with the first approver and goes up one at a time', function (): void {
    expect(approvalChain()->nextFrom($this->ana->id, null, $this->today))->toBe($this->state->id)
        ->and(approvalChain()->nextFrom($this->ana->id, $this->state->id, $this->today))->toBe($this->regional->id)
        ->and(approvalChain()->nextFrom($this->ana->id, $this->regional->id, $this->today))->toBe($this->director->id);
});

it('skips_inactive_and_on_vacation', function (): void {
    $this->state->update(['deactivated_at' => now(), 'terminated_on' => now()->toDateString()]);
    onVacation($this->regional);

    expect(approvalChain()->nextFrom($this->ana->id, null, $this->today))->toBe($this->director->id)
        // Back from vacations the regional one is the next again.
        ->and(approvalChain()->nextFrom($this->ana->id, null, CarbonImmutable::parse('2026-11-23')))->toBe($this->regional->id);
});

it('does not skip who is on vacation in a company without Vacaciones', function (): void {
    onVacation($this->state);
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['expenses'], CarbonImmutable::now(config('app.display_timezone')));

    expect(approvalChain()->nextFrom($this->ana->id, null, $this->today))->toBe($this->state->id);
});

it('no_one_above_goes_to_accounting', function (): void {
    onVacation($this->director);

    expect(approvalChain()->nextFrom($this->ana->id, $this->director->id, $this->today))->toBeNull()
        ->and(approvalChain()->nextFrom($this->ana->id, $this->regional->id, $this->today))->toBeNull()
        ->and(approvalChain()->nextFrom($this->director->id, null, $this->today))->toBeNull();
});
