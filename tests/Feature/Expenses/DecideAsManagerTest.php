<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\DecideAsManager;
use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Jobs\ExpenseDecided;
use App\Modules\Expenses\Jobs\ExpenseToAccounting;
use App\Modules\Expenses\Jobs\ExpenseToApprove;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\Decider;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

mutates(DecideAsManager::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create());
    // Tuesday 3 November 2026, noon in Mexico City.
    $this->travelTo('2026-11-03 18:00:00');
    Queue::fake();
    // Ana, an adviser of Nuevo León, reports to the state coordinator, who reports to the regional one.
    $this->regional = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->state = Employee::factory()->reportingTo($this->regional)->create();
    $this->ana = Employee::factory()->reportingTo($this->state)->create();
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'approval_levels' => 2]);
    $this->accountant = memberOf($this->tenant, TenantRole::Accounting);
});

/**
 * A request of Ana with the state coordinator at its first of two levels, asked on Monday 2 November.
 *
 * @param  array<string, mixed>  $attributes
 */
function stateHasIt(array $attributes = []): ExpenseRequest
{
    return ExpenseRequest::factory()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'approver_employee_id' => test()->state->id, 'required_levels' => 2, ...$attributes]);
}

function managerDecides(ExpenseRequest $request, Employee $manager, bool $approve, ?string $reason = null): ExpenseRequest
{
    return resolve(DecideAsManager::class)->handle($request->id, $approve, Decider::manager($manager->id), $reason);
}

it('hands an approved first level to the next manager up, from today', function (): void {
    $request = managerDecides(stateHasIt(), $this->state, true)->refresh();

    expect($request->only(['status', 'current_level', 'approver_employee_id']))->toBe(['status' => RequestStatus::AwaitingManager, 'current_level' => 2, 'approver_employee_id' => $this->regional->id])
        ->and($request->step_started_on->toDateString())->toBe('2026-11-03')
        ->and(ExpenseApproval::query()->sole()->only(['request_id', 'level', 'approver_employee_id', 'decided_by_employee_id', 'decided_by_user_id', 'decision', 'reason']))->toBe([
            'request_id' => $request->id, 'level' => 1, 'approver_employee_id' => $this->state->id, 'decided_by_employee_id' => $this->state->id, 'decided_by_user_id' => null, 'decision' => ApprovalDecision::Approved, 'reason' => null,
        ]);
    Queue::assertPushed(ExpenseToApprove::class, fn (ExpenseToApprove $job): bool => $job->requestId === $request->id && $job->managerId === $this->regional->id);
    Queue::assertNotPushed(ExpenseToAccounting::class);
});

it('takes two levels, state then regional, before an advance reaches accounting to be released', function (): void {
    $request = managerDecides(stateHasIt(), $this->state, true);
    $request = managerDecides($request, $this->regional, true)->refresh();

    expect($request->only(['status', 'current_level', 'approver_employee_id']))->toBe(['status' => RequestStatus::AwaitingAccounting, 'current_level' => 2, 'approver_employee_id' => null])
        ->and(ExpenseApproval::query()->orderBy('level')->pluck('level')->all())->toBe([1, 2]);
    Queue::assertPushed(ExpenseToAccounting::class, fn (ExpenseToAccounting $job): bool => $job->requestId === $request->id && $job->status === RequestStatus::AwaitingAccounting && $job->userId === $this->accountant->id);
    Queue::assertNotPushed(ExpenseDecided::class);
});

it('reimbursement_goes_to_review_not_release: after its managers a reimbursement is reviewed receipt by receipt', function (): void {
    $request = stateHasIt(['kind' => RequestKind::Reimbursement, 'required_levels' => 1]);

    expect(managerDecides($request, $this->state, true)->refresh()->status)->toBe(RequestStatus::InReview);
    Queue::assertPushed(ExpenseToAccounting::class, fn (ExpenseToAccounting $job): bool => $job->status === RequestStatus::InReview);
});

it('goes to accounting when nobody is left above before its levels are done', function (): void {
    $this->regional->forceFill(['deactivated_at' => now(), 'terminated_on' => '2026-11-01'])->save();

    $request = managerDecides(stateHasIt(), $this->state, true)->refresh();

    expect($request->only(['status', 'current_level', 'approver_employee_id']))->toBe(['status' => RequestStatus::AwaitingAccounting, 'current_level' => 1, 'approver_employee_id' => null]);
    Queue::assertNotPushed(ExpenseToApprove::class);
});

it('rejects with its reason, which the person reads, and tells them', function (): void {
    $request = managerDecides(stateHasIt(), $this->state, false, '  Ya no hay presupuesto este mes.  ')->refresh();

    expect($request->only(['status', 'approver_employee_id']))->toBe(['status' => RequestStatus::Rejected, 'approver_employee_id' => null])
        ->and(ExpenseApproval::query()->sole()->only(['level', 'decision', 'reason']))->toBe(['level' => 1, 'decision' => ApprovalDecision::Rejected, 'reason' => 'Ya no hay presupuesto este mes.']);
    Queue::assertPushed(ExpenseDecided::class, fn (ExpenseDecided $job): bool => $job->requestId === $request->id && $job->status === RequestStatus::Rejected);
    Queue::assertNotPushed(ExpenseToAccounting::class);
});

it('asks for the reason of a rejection, 5 to 500 characters', function (?string $reason): void {
    $request = stateHasIt();

    expect(fn () => managerDecides($request, $this->state, false, $reason))->toThrow(ValidationException::class);
    expect($request->refresh()->status)->toBe(RequestStatus::AwaitingManager)
        ->and(ExpenseApproval::query()->count())->toBe(0);
})->with([
    'none' => [null],
    'four characters' => ['  Nop  '],
    '501 characters' => [str_repeat('a', 501)],
]);

it('takes a reason of exactly 5 and of exactly 500 characters', function (string $reason): void {
    expect(managerDecides(stateHasIt(), $this->state, false, $reason)->status)->toBe(RequestStatus::Rejected);
})->with([
    'five' => ['Caro.'],
    'five hundred' => [str_repeat('a', 500)],
]);

it('does not exist for a manager who never had it', function (): void {
    $peer = Employee::factory()->reportingTo($this->regional)->create();

    expect(fn () => managerDecides(stateHasIt(), $peer, true))->toThrow(ModelNotFoundException::class)
        ->and(fn () => managerDecides(stateHasIt(), $this->regional, true))->toThrow(ModelNotFoundException::class);
});

it('tells a manager who answers twice that it was answered, and keeps one approval of the level', function (): void {
    $request = managerDecides(stateHasIt(), $this->state, true);

    expect(fn () => managerDecides($request, $this->state, true))->toThrow(AlreadyDecided::class, 'Esta solicitud ya fue respondida.')
        ->and(fn () => managerDecides($request, $this->state, false, 'Lo pensé mejor'))->toThrow(AlreadyDecided::class);
    expect(ExpenseApproval::query()->count())->toBe(1)
        ->and($request->refresh()->approver_employee_id)->toBe($this->regional->id);
});

it('tells the state manager who answers after the step went up to the regional one that it was answered', function (): void {
    $request = stateHasIt(['approver_employee_id' => $this->regional->id]);
    ExpenseApproval::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'level' => 1, 'approver_employee_id' => $this->state->id, 'decided_by_employee_id' => null, 'decision' => ApprovalDecision::Escalated]);

    expect(fn () => managerDecides($request, $this->state, true))->toThrow(AlreadyDecided::class);
    expect($request->refresh()->only(['status', 'approver_employee_id']))->toBe(['status' => RequestStatus::AwaitingManager, 'approver_employee_id' => $this->regional->id]);
});

it('tells a manager that a request cancelled before their answer was answered', function (): void {
    $request = stateHasIt();
    $request->forceFill(['status' => RequestStatus::Cancelled, 'cancelled_at' => now()])->save();

    expect(fn () => managerDecides($request, $this->state, true))->toThrow(AlreadyDecided::class);
});

it('starts the next step on the day of Mexico City, not of UTC', function (): void {
    // 05:00 UTC of Wednesday is still Tuesday 23:00 in Mexico City.
    $this->travelTo('2026-11-04 05:00:00');

    expect(managerDecides(stateHasIt(), $this->state, true)->step_started_on->toDateString())->toBe('2026-11-03');
});

it('lets no manager of another company decide it', function (): void {
    $request = stateHasIt();
    workIn(Tenant::factory()->create());

    expect(fn () => managerDecides($request, $this->state, true))->toThrow(ModelNotFoundException::class);
});

it('logs the level that was decided, not the one it moved on to', function (): void {
    Log::spy();

    managerDecides(stateHasIt(), $this->state, true);

    Log::shouldHaveReceived('info')->with('expenses.request_approved', Mockery::on(fn (array $context): bool => $context['level'] === 1 && $context['status'] === 'awaiting_manager'));
});
