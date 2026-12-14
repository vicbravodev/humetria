<?php

declare(strict_types=1);

use App\Modules\Assistant\Support\Readers\ExpensesReader;
use App\Modules\Assistant\Tools\GetComplianceOverview;
use App\Modules\Expenses\Contracts\ExpenseOverview;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseReversal;
use App\Modules\Expenses\Support\CompanyExpenseOverview;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;

mutates(ExpensesReader::class, CompanyExpenseOverview::class);

beforeEach(function (): void {
    $this->a = Tenant::factory()->create();
    $this->b = Tenant::factory()->create();
    // Friday 20 November 2026, noon in Mexico City: the month is November.
    $this->travelTo('2026-11-20 18:00:00');
    $this->scope = assistantScopeIn($this->a);
});

/** The line of Gastos in the compliance overview, or null when Humi does not tell it. */
function expensesLine(object $test): ?array
{
    return array_values(array_filter(toolCard(GetComplianceOverview::class, $test->scope)['rows'], fn (array $row): bool => $row['key'] === 'expenses'))[0] ?? null;
}

/**
 * A company with something in every step: one request with its manager, two advances to release, a reimbursement in
 * review and one to pay, an advance to return ($3,000.00 left over), one overdue ($4,200.00), and November's accepted
 * receipts: a hotel whose invoice the SAT cancelled and a meal.
 */
function expensesEverywhere(Tenant $tenant): Employee
{
    $person = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Solís']);
    $request = fn (RequestStatus $status, bool $reimbursement = false, array $attributes = []): ExpenseRequest => ($reimbursement ? ExpenseRequest::factory()->reimbursement() : ExpenseRequest::factory())
        ->status($status)->create(['tenant_id' => $tenant->id, 'employee_id' => $person->id, ...$attributes]);
    $hotel = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hospedaje']);
    $food = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Alimentos']);

    $request(RequestStatus::AwaitingManager);
    $request(RequestStatus::AwaitingAccounting);
    $request(RequestStatus::AwaitingAccounting);
    $request(RequestStatus::InReview, reimbursement: true);
    $toPay = $request(RequestStatus::Approved, reimbursement: true);
    ExpenseLine::factory()->invoiced('6f1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d')->create(['tenant_id' => $tenant->id, 'request_id' => $toPay->id, 'category_id' => $hotel->id, 'status' => LineStatus::Accepted, 'sat_status' => SatStatus::Cancelled, 'amount_cents' => 1_000_00]);
    // Approved with $4,200.00 given and $1,200.00 of it proven: $3,000.00 to return.
    $toReturn = $request(RequestStatus::Approved, attributes: ['released_cents' => 4_200_00, 'released_at' => '2026-11-05 18:00:00', 'proof_due_on' => '2026-11-25']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $tenant->id, 'request_id' => $toReturn->id, 'category_id' => $food->id, 'status' => LineStatus::Accepted, 'amount_cents' => 1_200_00]);
    $request(RequestStatus::Released, attributes: ['overdue_at' => '2026-11-19 18:00:00']);
    // Settled, rejected and the overdue one already resolved wait for nobody.
    $request(RequestStatus::Settled);
    $request(RequestStatus::Rejected);
    $request(RequestStatus::Released, attributes: ['overdue_at' => '2026-11-19 18:00:00', 'overdue_resolution' => 'returned']);

    return $person;
}

it('tells Gastos is up to date while nothing waits for the company', function (): void {
    expect(expensesLine($this))->toBe([
        'key' => 'expenses',
        'label' => 'Gastos',
        'state' => 'up_to_date',
        'stateLabel' => 'Al día',
        'summary' => 'No hay gastos por atender.',
        'link' => "/admin/{$this->a->slug}/expenses/requests",
    ]);
});

it('stays up to date while requests are only with their managers, and says so', function (): void {
    ExpenseRequest::factory()->status(RequestStatus::AwaitingManager)->count(2)->create(['tenant_id' => $this->a->id]);

    expect(expensesLine($this))->toMatchArray(['state' => 'up_to_date', 'summary' => 'No hay gastos por atender. 2 solicitudes siguen con sus jefes.']);
});

it('counts what waits, overdue first, never of another company', function (): void {
    expensesEverywhere($this->a);
    expensesEverywhere($this->b);
    workIn($this->a);

    expect(expensesLine($this))->toBe([
        'key' => 'expenses',
        'label' => 'Gastos',
        'state' => 'pending',
        'stateLabel' => 'Pendiente',
        'summary' => 'Hay 1 anticipo vencido sin comprobar, 2 anticipos por liberar, 1 solicitud por revisar, 1 reembolso por pagar y 1 anticipo por devolver. 1 solicitud sigue con su jefe. Este mes, 1 factura está cancelada o el SAT no la encuentra. Lo más comprobado del mes: Alimentos.',
        'link' => "/admin/{$this->a->slug}/expenses/requests?tab=overdue",
    ]);
});

it('links to the first tab that waits', function (RequestStatus $status, bool $reimbursement, string $tab): void {
    ($reimbursement ? ExpenseRequest::factory()->reimbursement() : ExpenseRequest::factory())->status($status)->create(['tenant_id' => $this->a->id]);

    expect(expensesLine($this)['link'])->toBe("/admin/{$this->a->slug}/expenses/requests?tab={$tab}");
})->with([
    'to release' => [RequestStatus::AwaitingAccounting, false, 'release'],
    'in review' => [RequestStatus::InReview, true, 'review'],
    'to pay' => [RequestStatus::Approved, true, 'pay'],
    'to return' => [RequestStatus::Approved, false, 'pay'],
]);

it('does not tell Gastos to a company without it', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));

    expect(expensesLine($this))->toBeNull();
});

it('reads counts and amounts only: never who asked, why, an RFC nor a folio', function (): void {
    expensesEverywhere($this->a);
    expensesEverywhere($this->b);
    workIn($this->a);

    $snapshot = resolve(ExpenseOverview::class)->snapshot();
    $serialized = (string) json_encode($snapshot, JSON_THROW_ON_ERROR);

    expect(get_object_vars($snapshot))->toBe([
        'awaitingManagers' => 1,
        'awaitingRelease' => 2,
        'inReview' => 1,
        'toPay' => 1,
        'toReturn' => 1,
        'toReturnCents' => 3_000_00,
        'overdue' => 1,
        'overdueCents' => 4_200_00,
        'monthProvenCents' => 2_200_00,
        'monthByCategory' => [['category' => 'Alimentos', 'cents' => 1_200_00], ['category' => 'Hospedaje', 'cents' => 1_000_00]],
        'monthCfdiCancelled' => 1,
        'monthCfdiNotFound' => 0,
        'monthInvoices' => 0,
        'monthVatCents' => 0,
        'monthWithheldCents' => 0,
        'monthLodgingTaxCents' => 0,
        'monthCompanyCardCents' => 0,
        'monthCompanyWalletCents' => 0,
    ])->and($serialized)->not->toContain('Ana Solís')
        ->not->toContain('Visita a la planta de Monterrey')
        ->not->toContain('AAA010101AAA')
        ->not->toContain('XAXX010101000')
        ->not->toContain('6f1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d');
});

/** An accepted line of November with what the reader read of a fixture of tests/Fixtures/expenses. */
function humiInvoice(Tenant $tenant, string $fixture, LineStatus $status = LineStatus::Accepted, string $day = '2026-11-10'): ExpenseLine
{
    $facts = App\Modules\Expenses\Support\CfdiReader::read((string) file_get_contents(__DIR__."/../../Fixtures/expenses/{$fixture}.xml"));
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $tenant->id]);

    return ExpenseLine::factory()->invoiced(strtolower($facts->uuid))->create(['tenant_id' => $tenant->id, 'request_id' => $request->id, 'category_id' => ExpenseCategory::factory()->create(['tenant_id' => $tenant->id])->id,
        'status' => $status, 'amount_cents' => $facts->totalCents, 'cfdi_total_cents' => $facts->totalCents, 'spent_on' => $day, 'cfdi' => $facts->breakdown?->toArray(), ...($status === LineStatus::Rejected ? ['rejection_reason' => 'No.'] : [])]);
}

it('tells the IVA broken down, the retentions to pay and the lodging tax of the invoices accepted this month, in amounts only', function (): void {
    humiInvoice($this->a, 'cfdi40-hotel');
    humiInvoice($this->a, 'cfdi40-fees');
    humiInvoice($this->a, 'cfdi40-border', LineStatus::Rejected);
    humiInvoice($this->a, 'cfdi40-flight', day: '2026-10-30');
    humiInvoice($this->b, 'cfdi40-fuel');
    workIn($this->a);

    $snapshot = resolve(ExpenseOverview::class)->snapshot();

    expect([$snapshot->monthInvoices, $snapshot->monthVatCents, $snapshot->monthWithheldCents, $snapshot->monthLodgingTaxCents])->toBe([2, 1_091_20, 620_00, 126_00])
        ->and(expensesLine($this)['summary'])->toEndWith("En las 2 facturas aceptadas del mes: IVA desglosado \$1,091.20\u{A0}MXN, retenciones por enterar \$620.00\u{A0}MXN e impuesto sobre hospedaje \$126.00\u{A0}MXN.");
});

it('says of one invoice accepted this month only what it has', function (): void {
    humiInvoice($this->a, 'cfdi40-fuel');

    expect(expensesLine($this)['summary'])->toEndWith("En la factura aceptada del mes: IVA desglosado \$137.93\u{A0}MXN.");
});

// C-27: what the company paid with its card or its wallet this month, the wallet to reconcile with its statement.
it('tells what the company paid this month with its card and its wallet, in amounts only', function (): void {
    $request = ExpenseRequest::factory()->status(RequestStatus::InReview)->create(['tenant_id' => $this->a->id, 'released_cents' => 5_000_00]);
    $category = ExpenseCategory::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Hospedaje']);
    $spent = fn (int $cents, string $paidWith, LineStatus $status = LineStatus::Accepted, string $day = '2026-11-10') => ExpenseLine::factory()->actual()->create(['tenant_id' => $this->a->id, 'request_id' => $request->id, 'category_id' => $category->id, 'amount_cents' => $cents, 'paid_with' => $paidWith, 'status' => $status, 'spent_on' => $day]);
    $spent(2_000_00, 'company_card');
    $spent(450_00, 'company_wallet');
    $spent(300_00, 'own');
    // Still to review, or of last month: not this month's.
    $spent(900_00, 'company_card', LineStatus::Pending);
    $spent(800_00, 'company_wallet', day: '2026-10-30');

    $snapshot = resolve(ExpenseOverview::class)->snapshot();

    expect([$snapshot->monthProvenCents, $snapshot->monthCompanyCardCents, $snapshot->monthCompanyWalletCents])->toBe([2_750_00, 2_000_00, 450_00])
        ->and(expensesLine($this)['summary'])->toContain("De lo comprobado del mes, la empresa pagó \$2,000.00\u{A0}MXN con su tarjeta y \$450.00\u{A0}MXN con su monedero, por conciliar con su estado de cuenta.");
});

it('says only the card, or only the wallet, when the company paid with one alone', function (string $paidWith, string $said): void {
    $request = ExpenseRequest::factory()->status(RequestStatus::InReview)->create(['tenant_id' => $this->a->id, 'released_cents' => 5_000_00]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->a->id, 'request_id' => $request->id, 'category_id' => ExpenseCategory::factory()->create(['tenant_id' => $this->a->id])->id, 'amount_cents' => 100_00, 'paid_with' => $paidWith, 'status' => LineStatus::Accepted]);

    expect(expensesLine($this)['summary'])->toContain($said);
})->with([
    'the card' => ['company_card', "De lo comprobado del mes, la empresa pagó \$100.00\u{A0}MXN con su tarjeta."],
    'the wallet' => ['company_wallet', "De lo comprobado del mes, la empresa pagó \$100.00\u{A0}MXN con su monedero, por conciliar con su estado de cuenta."],
]);

it('says a single thing that waits without a list', function (): void {
    ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create(['tenant_id' => $this->a->id]);

    expect(expensesLine($this)['summary'])->toBe('Hay 1 anticipo por liberar.');
});

it('puts two categories of the same amount in the order of their names', function (): void {
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $this->a->id]);

    foreach (['Transporte', 'Alimentos'] as $name) {
        $category = ExpenseCategory::factory()->create(['tenant_id' => $this->a->id, 'name' => $name]);
        ExpenseLine::factory()->actual()->create(['tenant_id' => $this->a->id, 'request_id' => $request->id, 'category_id' => $category->id, 'status' => LineStatus::Accepted, 'amount_cents' => 500_00]);
    }

    expect(resolve(ExpenseOverview::class)->snapshot()->monthByCategory)->toBe([['category' => 'Alimentos', 'cents' => 500_00], ['category' => 'Transporte', 'cents' => 500_00]]);
});

it('reads where Gastos stands in four queries when nothing was proven this month: no catalog read', function (): void {
    ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create(['tenant_id' => $this->a->id]);

    // The lines' totals, the advances, the requests by status and the categories proven.
    $this->expectsDatabaseQueryCount(4);

    expect(resolve(ExpenseOverview::class)->snapshot()->monthByCategory)->toBe([]);
});

// C-29: undoing is internal to accounting. Humi tells accounting how many of its decisions it undid this month, a count only
// (never what, whose, who undid it nor why), and tells nobody else.
it('tells accounting how many of its decisions it undid this month, and nobody else', function (): void {
    $reversal = fn (string $undoneAt, ?Tenant $tenant = null) => ExpenseReversal::factory()->create(['tenant_id' => ($tenant ?? $this->a)->id, 'request_id' => ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Settled)->create(['tenant_id' => ($tenant ?? $this->a)->id]), 'decided_at' => '2026-10-20 18:00:00', 'undone_at' => $undoneAt]);
    // The first instant of November in Mexico City counts.
    $reversal('2026-11-01 06:00:00');
    $reversal('2026-11-19 18:00:00');
    // Of October in Mexico City, or of another company: not this month's.
    $reversal('2026-11-01 05:59:00');
    $reversal('2026-11-10 18:00:00', $this->b);
    $this->scope = assistantScopeIn($this->a, TenantRole::Accounting);

    expect(expensesLine($this))->toMatchArray(['state' => 'up_to_date', 'summary' => 'No hay gastos por atender. Este mes, contabilidad deshizo 2 de sus decisiones.']);

    ExpenseReversal::query()->whereNot('undone_at', '2026-11-19 18:00:00')->delete();

    expect(expensesLine($this)['summary'])->toBe('No hay gastos por atender. Este mes, contabilidad deshizo 1 de sus decisiones.');

    $this->scope = assistantScopeIn($this->a);

    expect(expensesLine($this)['summary'])->toBe('No hay gastos por atender.');
});
