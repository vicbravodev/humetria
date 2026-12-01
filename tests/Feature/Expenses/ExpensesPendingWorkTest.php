<?php

declare(strict_types=1);

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\ExpensesPendingWork;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;

mutates(ExpensesPendingWork::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['slug' => 'acme']));
    $this->travelTo('2026-11-04 18:00:00');
    $this->accountant = inRoster(memberHolding($this->tenant, ['approve-expenses-accounting', 'view-expenses']), $this->tenant);
    $area = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ventas']);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'area_id' => $area->id, 'name' => 'Ana Solís']);
    $this->source = resolve(ExpensesPendingWork::class);
});

/** @param  array<string, mixed>  $attributes */
function expenseWaiting(Employee $person, RequestStatus $status, array $attributes = []): ExpenseRequest
{
    return ExpenseRequest::factory()->status($status)->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, ...$attributes]);
}

function receiptOf(ExpenseRequest $request, LineStatus $status): ExpenseLine
{
    return ExpenseLine::factory()->actual()->create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'status' => $status, 'rejection_reason' => $status === LineStatus::Rejected ? 'Sin factura' : null]);
}

/** @return list<string> */
function expensesPendingTitles(User $user): array
{
    return array_map(fn (PendingItem $item): string => $item->title, test()->source->items($user, 10));
}

it('is one of the sources of Pendientes, of Gastos', function (): void {
    expect(array_map(fn (PendingWork $source): string => $source::class, [...app()->tagged(PendingWork::TAG)]))->toContain(ExpensesPendingWork::class)
        ->and($this->source->module())->toBe('expenses');
});

it('applies only to whoever approves as accounting', function (): void {
    expect($this->source->appliesTo($this->accountant))->toBeTrue()
        ->and($this->source->appliesTo(memberOf($this->tenant, TenantRole::Committee)))->toBeFalse();
});

it('brings an advance to release, with its amount, who asked, their area and when it falls due', function (): void {
    $advance = expenseWaiting($this->ana, RequestStatus::AwaitingAccounting, ['amount_cents' => 12_840_00, 'step_started_on' => '2026-11-02']);

    expect($this->source->items($this->accountant, 10))->toEqual([new PendingItem(
        'expenses',
        "Anticipo por \$12,840.00\u{00A0}MXN",
        'Ana Solís',
        'Ventas',
        '2026-11-02',
        // Three business days after Monday.
        '2026-11-05',
        "/admin/acme/expenses/requests/{$advance->id}",
        'Aprobar',
    )])->and($this->source->count($this->accountant))->toBe(1);
});

it('falls due after the business days the company set', function (): void {
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'escalation_business_days' => 5]);
    expenseWaiting($this->ana, RequestStatus::AwaitingAccounting, ['step_started_on' => '2026-11-02']);

    expect($this->source->items($this->accountant, 10)[0]->dueOn)->toBe('2026-11-09');
});

it('brings a review only while it has a receipt for accounting to look at', function (): void {
    $proof = expenseWaiting($this->ana, RequestStatus::InReview);
    receiptOf($proof, LineStatus::Pending);
    $reimbursement = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'amount_cents' => 950_50]);
    receiptOf($reimbursement, LineStatus::Pending);
    // It waits on the person to replace a rejected receipt, not on accounting.
    $onThePerson = expenseWaiting($this->ana, RequestStatus::InReview);
    receiptOf($onThePerson, LineStatus::Rejected);
    // With the manager, released or done: not for accounting.
    expenseWaiting($this->ana, RequestStatus::AwaitingManager);
    expenseWaiting($this->ana, RequestStatus::Released);
    expenseWaiting($this->ana, RequestStatus::Settled);

    $items = $this->source->items($this->accountant, 10);

    expect(array_map(fn (PendingItem $item): array => [$item->title, $item->action], $items))->toEqualCanonicalizing([
        ['Comprobación por revisar', 'Revisar'],
        ["Reembolso por \$950.50\u{00A0}MXN", 'Revisar'],
    ])->and($this->source->count($this->accountant))->toBe(2);
});

it('never shows whoever approves as accounting what they asked for themself', function (): void {
    $own = Employee::query()->where('email', $this->accountant->email)->sole();
    expenseWaiting($own, RequestStatus::AwaitingAccounting);
    expenseWaiting($this->ana, RequestStatus::AwaitingAccounting, ['amount_cents' => 100_00]);

    expect(expensesPendingTitles($this->accountant))->toBe(["Anticipo por \$100.00\u{00A0}MXN"])
        ->and($this->source->count($this->accountant))->toBe(1);
});

it('shows the owner what they asked for when nobody else may decide as accounting, and not once somebody does', function (): void {
    $alone = Tenant::factory()->create(['slug' => 'sola']);
    workIn($alone);
    $owner = ownerOf($alone);
    $own = Employee::factory()->create(['tenant_id' => $alone->id, 'email' => $owner->email]);
    expenseWaiting($own, RequestStatus::AwaitingAccounting);

    expect($this->source->items($owner, 10))->toHaveCount(1)
        ->and($this->source->count($owner))->toBe(1);

    accountantOf($alone);

    expect($this->source->items($owner, 10))->toBe([])
        ->and($this->source->count($owner))->toBe(0);
});

it('hands the one that has waited longest first, up to the limit', function (): void {
    expenseWaiting($this->ana, RequestStatus::AwaitingAccounting, ['amount_cents' => 200_00, 'step_started_on' => '2026-11-03']);
    expenseWaiting($this->ana, RequestStatus::AwaitingAccounting, ['amount_cents' => 100_00, 'step_started_on' => '2026-11-02']);

    expect(array_map(fn (PendingItem $item): string => $item->since, $this->source->items($this->accountant, 1)))->toBe(['2026-11-02'])
        ->and(expensesPendingTitles($this->accountant))->toBe(["Anticipo por \$100.00\u{00A0}MXN", "Anticipo por \$200.00\u{00A0}MXN"]);
});

it('never brings the requests of another company', function (): void {
    $other = Tenant::factory()->create();
    expenseWaiting(Employee::factory()->create(['tenant_id' => $other->id]), RequestStatus::AwaitingAccounting);

    expect($this->source->items($this->accountant, 10))->toBe([])
        ->and($this->source->count($this->accountant))->toBe(0);
});

it('counts in five queries: who the person is, whether they are the owner alone (money A4), and how many wait', function (): void {
    expenseWaiting($this->ana, RequestStatus::AwaitingAccounting);
    receiptOf(expenseWaiting($this->ana, RequestStatus::InReview), LineStatus::Pending);

    // Its roles and permissions, which a panel page has already read.
    $this->source->appliesTo($this->accountant);

    $this->expectsDatabaseQueryCount(5);
    expect($this->source->count($this->accountant))->toBe(2);
});

it('reads its rows in the same queries whatever their number', function (): void {
    foreach (range(1, 3) as $ignored) {
        expenseWaiting(Employee::factory()->create(['tenant_id' => $this->tenant->id]), RequestStatus::AwaitingAccounting);
    }

    // Its roles and permissions, which a panel page has already read.
    $this->source->appliesTo($this->accountant);

    // Who the person is, whether they are the owner alone (three), the requests, the people and their areas, the settings
    // and the company's slug.
    $this->expectsDatabaseQueryCount(9);
    expect($this->source->items($this->accountant, 10))->toHaveCount(3);
});

it('needs the page it links to: whoever may resolve but not view expenses gets nothing', function (): void {
    workIn($company = Tenant::factory()->create());
    $blind = memberHolding($company, ['approve-expenses-accounting']);
    expenseWaiting(Employee::factory()->create(['tenant_id' => $company->id]), RequestStatus::AwaitingAccounting);

    expect($this->source->appliesTo($blind))->toBeFalse()
        ->and($this->source->count($blind))->toBe(0)
        ->and($this->source->items($blind, 10))->toBe([]);
});

it('counts in five queries when the person also asks for expenses: whether they are the owner alone', function (): void {
    expenseWaiting($this->ana, RequestStatus::AwaitingAccounting);
    // Its roles and permissions, which a panel page has already read.
    $this->source->appliesTo($this->accountant);

    // Who the person is, the member, who else approves as accounting (two), and how many wait.
    $this->expectsDatabaseQueryCount(5);
    expect($this->source->count($this->accountant))->toBe(1);
});

it('brings nothing to whoever approves as accounting whom the roster cannot tell apart (money A4)', function (): void {
    expenseWaiting($this->ana, RequestStatus::AwaitingAccounting);
    $stranger = memberOf($this->tenant, TenantRole::Accounting);

    expect($this->source->items($stranger, 10))->toBe([])
        ->and($this->source->count($stranger))->toBe(0)
        ->and($this->source->count($this->accountant))->toBe(1);
});
