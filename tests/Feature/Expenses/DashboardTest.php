<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\CompanyExpenseOverview;
use App\Modules\Expenses\Support\DashboardCsv;
use App\Modules\Expenses\Support\DashboardFilters;
use App\Modules\Expenses\Support\DashboardPages;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\Tenancy\Support\RoutePermissions;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

mutates(DashboardPages::class);
mutates(DashboardCsv::class);
mutates(DashboardFilters::class);

// The session and the company (platform roles, company, membership, roles and permissions); who asked for anything (the
// people and their areas), the centers, the categories and projects; the lines' totals, the page of lines, its count and
// its requests; the amounts approved, the advances and the groups; the trends (approved, proven and overdue by month, and
// advances given by day: one grouped read each); and the layout (Humi, the company switcher, the alerts).
// Four more since the menu counts what waits in Pendientes for the owner: Vacaciones and Asistencia (one each) and Gastos
// (who they are, and how many wait).
const EXPENSES_DASHBOARD_QUERIES = 32;

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    // Friday 20 November 2026, noon in Mexico City: the period opens on November.
    $this->travelTo('2026-11-20 18:00:00');
    Queue::fake();
    $this->north = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->south = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Sur']);
    $this->sales = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ventas']);
    $this->ops = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Operaciones']);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Solís', 'work_center_id' => $this->north->id, 'area_id' => $this->sales->id]);
    $this->beto = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beto Ruiz', 'work_center_id' => $this->south->id, 'area_id' => $this->ops->id]);
    $this->caro = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Caro Luz', 'work_center_id' => $this->north->id, 'area_id' => $this->ops->id]);
    $this->hotel = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hospedaje']);
    $this->food = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Comidas']);
    $this->client = ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Cliente Acme']);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function spendRequest(Employee $person, RequestStatus $status, string $askedAt, array $attributes = [], bool $reimbursement = false): ExpenseRequest
{
    $factory = $reimbursement ? ExpenseRequest::factory()->reimbursement() : ExpenseRequest::factory();

    return $factory->status($status)->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'created_at' => $askedAt, ...$attributes]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function spentLine(ExpenseRequest $request, ExpenseCategory $category, int $cents, string $on, LineStatus $status, array $attributes = []): ExpenseLine
{
    // A line the SAT answered for has its invoice.
    $factory = isset($attributes['sat_status']) ? ExpenseLine::factory()->invoiced(fake()->uuid()) : ExpenseLine::factory()->actual();

    return $factory->create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'category_id' => $category->id, 'amount_cents' => $cents, 'spent_on' => $on, 'status' => $status, ...$attributes]);
}

/** November of acme: two centers, three people, approved and rejected requests, advances open, overdue and to return. */
function novemberSpend(): void
{
    $t = test();
    // Ana's reimbursement for the client, approved: a hotel with an invoice the SAT says was cancelled, and a meal without one above its cap.
    $reimbursed = spendRequest($t->ana, RequestStatus::Approved, '2026-11-03 18:00:00', ['amount_cents' => 1_500_50, 'project_id' => $t->client->id], reimbursement: true);
    spentLine($reimbursed, $t->hotel, 1_000_25, '2026-11-02', LineStatus::Accepted, ['deductible' => true, 'sat_status' => SatStatus::Cancelled]);
    spentLine($reimbursed, $t->food, 500_25, '2026-11-03', LineStatus::Accepted, ['exceeds_policy' => true]);
    // Beto's advance, given and overdue, with a receipt not reviewed yet whose invoice the SAT does not know.
    $overdue = spendRequest($t->beto, RequestStatus::Released, '2026-11-04 18:00:00', ['amount_cents' => 3_000_00, 'released_cents' => 3_000_00, 'overdue_at' => '2026-11-19 18:00:00']);
    ExpenseLine::factory()->create(['tenant_id' => $t->tenant->id, 'request_id' => $overdue->id, 'phase' => LinePhase::Estimate, 'category_id' => $t->hotel->id, 'amount_cents' => 3_000_00]);
    spentLine($overdue, $t->hotel, 800_00, '2026-11-05', LineStatus::Pending, ['deductible' => true, 'sat_status' => SatStatus::NotFound]);
    // Beto's settled reimbursement: a meal with its invoice.
    $settled = spendRequest($t->beto, RequestStatus::Settled, '2026-11-06 18:00:00', ['amount_cents' => 250_75], reimbursement: true);
    spentLine($settled, $t->food, 250_75, '2026-11-06', LineStatus::Accepted, ['deductible' => true, 'sat_status' => SatStatus::Valid]);
    // Ana's advance in review: its receipt is not accepted yet.
    $inReview = spendRequest($t->ana, RequestStatus::InReview, '2026-11-10 18:00:00', ['amount_cents' => 1_000_00, 'released_cents' => 1_000_00]);
    spentLine($inReview, $t->hotel, 400_00, '2026-11-11', LineStatus::Pending);
    // Caro's advance of October, proven for less than it was given: $800 to return.
    $toReturn = spendRequest($t->caro, RequestStatus::Approved, '2026-10-20 18:00:00', ['amount_cents' => 2_000_00, 'released_cents' => 2_000_00]);
    spentLine($toReturn, $t->food, 1_200_00, '2026-10-25', LineStatus::Accepted);
    // Rejected: never approved, whatever it asked.
    spendRequest($t->beto, RequestStatus::Rejected, '2026-11-05 18:00:00', ['amount_cents' => 9_999_00]);
    // Spent in December: outside the period.
    spentLine($reimbursed, $t->hotel, 70_00, '2026-12-01', LineStatus::Accepted);
    // Another company's: never here.
    $other = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['created_at' => '2026-11-03 18:00:00']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $other->tenant_id, 'request_id' => $other->id, 'status' => LineStatus::Accepted, 'amount_cents' => 5_000_00]);
}

it('lets whoever views expenses see the dashboard', function (): void {
    expect(RoutePermissions::for('tenant.expenses.index'))->toBe('view-expenses')
        ->and(RoutePermissions::for('tenant.expenses.people.search'))->toBe('view-expenses')
        ->and(RoutePermissions::anyOf('tenant.work-centers.options'))->toContain('view-expenses')
        ->and(RoutePermissions::anyOf('tenant.areas.options'))->toContain('view-expenses');

    // Only whoever manages Gastos is sent on to set it up (and exports).
    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.index', $this->tenant))->assertInertia(fn (Assert $page) => $page->where('canManage', true));
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(route('tenant.expenses.index', $this->tenant))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->actingAs(memberOf($this->tenant, TenantRole::Accounting))->get(route('tenant.expenses.index', $this->tenant))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    // Accounting narrows by center and area like anyone who views expenses.
    $this->get(route('tenant.work-centers.options', $this->tenant))->assertOk();
    $this->get(route('tenant.areas.options', $this->tenant))->assertOk();
});

it('adds up the month to the cent: approved, proven, not deductible, above the policy, advances and invoices', function (): void {
    novemberSpend();

    $this->actingAs(memberOf($this->tenant, TenantRole::Accounting))->get(route('tenant.expenses.index', $this->tenant))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/index')
            ->where('hasRequests', true)
            ->where('filters', ['from' => '2026-11-01', 'to' => '2026-11-30', 'center' => null, 'area' => null, 'person' => null, 'category' => null, 'project' => null])
            ->where('summary', [
                'approved' => ['count' => 4, 'amount' => '5751.25'],
                'proven' => ['count' => 3, 'amount' => '1751.25'],
                'provenPercent' => 30,
                'nonDeductible' => '500.25',
                'nonDeductiblePercent' => 29,
                'exceeding' => 1,
                'open' => ['count' => 2, 'amount' => '4000.00'],
                'toReturn' => ['count' => 1, 'amount' => '800.00'],
                'overdue' => ['count' => 1, 'amount' => '3000.00'],
                'cfdiCancelled' => 1,
                'cfdiNotFound' => 1,
            ])
            ->where('groups', [
                ['key' => 'centers', 'title' => 'Centros de trabajo', 'rows' => [['id' => $this->north->id, 'name' => 'Planta Norte', 'amount' => '1500.50', 'count' => 2], ['id' => $this->south->id, 'name' => 'Planta Sur', 'amount' => '250.75', 'count' => 1]]],
                ['key' => 'areas', 'title' => 'Áreas', 'rows' => [['id' => $this->sales->id, 'name' => 'Ventas', 'amount' => '1500.50', 'count' => 2], ['id' => $this->ops->id, 'name' => 'Operaciones', 'amount' => '250.75', 'count' => 1]]],
                ['key' => 'people', 'title' => 'Personas', 'rows' => [['id' => $this->ana->id, 'name' => 'Ana Solís', 'amount' => '1500.50', 'count' => 2], ['id' => $this->beto->id, 'name' => 'Beto Ruiz', 'amount' => '250.75', 'count' => 1]]],
                ['key' => 'categories', 'title' => 'Categorías', 'rows' => [['id' => $this->hotel->id, 'name' => 'Hospedaje', 'amount' => '1000.25', 'count' => 1], ['id' => $this->food->id, 'name' => 'Comidas', 'amount' => '751.00', 'count' => 2]]],
                ['key' => 'projects', 'title' => 'Proyectos', 'rows' => [['id' => $this->client->id, 'name' => 'Cliente Acme', 'amount' => '1500.50', 'count' => 2], ['id' => 'none', 'name' => 'Sin proyecto', 'amount' => '250.75', 'count' => 1]]],
            ])
            ->where('shares', ['total' => '1751.25', 'rows' => [
                ['id' => $this->hotel->id, 'name' => 'Hospedaje', 'amount' => '1000.25', 'percent' => '57.1'],
                ['id' => $this->food->id, 'name' => 'Comidas', 'amount' => '751.00', 'percent' => '42.9'],
            ]])
            ->where('categories', [['id' => $this->food->id, 'name' => 'Comidas'], ['id' => $this->hotel->id, 'name' => 'Hospedaje']])
            ->where('projects', [['id' => $this->client->id, 'name' => 'Cliente Acme']])
            ->where('lines.total', 5)
            ->where('lines.data.0', fn ($line) => $line['spentOn'] === '2026-11-11' && $line['name'] === 'Ana Solís' && $line['category'] === 'Hospedaje' && $line['project'] === null
                && $line['amount'] === '400.00' && $line['status'] === 'pending' && $line['deductible'] === false && $line['exceedsPolicy'] === false && $line['sat'] === null)
            ->where('lines.data.4.project', 'Cliente Acme'));
});

/**
 * Six months of acme, of the 1st of June to November in Mexico City: approved, proven and gone overdue; and advances given
 * on the last seven days.
 */
function sixMonthsSpend(): void
{
    $t = test();
    // Approved: $2,000 in October, $3,000 in November (and one rejected, never approved).
    $october = spendRequest($t->ana, RequestStatus::Approved, '2026-10-10 18:00:00', ['amount_cents' => 2_000_00], reimbursement: true);
    $november = spendRequest($t->ana, RequestStatus::Settled, '2026-11-03 18:00:00', ['amount_cents' => 1_000_00], reimbursement: true);
    spendRequest($t->beto, RequestStatus::Approved, '2026-11-04 18:00:00', ['amount_cents' => 2_000_00], reimbursement: true);
    spendRequest($t->beto, RequestStatus::Rejected, '2026-11-04 18:00:00', ['amount_cents' => 9_00]);
    // The 1st of June at midnight in Mexico City is inside; a minute before, the 31st of May, is not.
    spendRequest($t->ana, RequestStatus::Settled, '2026-06-01 06:00:00', ['amount_cents' => 5_00], reimbursement: true);
    spendRequest($t->ana, RequestStatus::Settled, '2026-06-01 05:59:00', ['amount_cents' => 7_00], reimbursement: true);
    // Proven: $800 in October, $600 in November (a receipt still pending counts nothing).
    spentLine($october, $t->hotel, 800_00, '2026-10-12', LineStatus::Accepted);
    spentLine($november, $t->food, 600_00, '2026-11-05', LineStatus::Accepted);
    spentLine($november, $t->food, 50_00, '2026-11-06', LineStatus::Pending);
    // Three advances asked in September: one gone overdue in October, two in November (the last at 23:30 of the 30th in
    // Mexico City); given on the 14th of November at midnight, the 13th a minute before, and today.
    spendRequest($t->beto, RequestStatus::Released, '2026-09-10 18:00:00', ['amount_cents' => 1_000_00, 'released_cents' => 1_000_00, 'released_at' => '2026-11-14 06:00:00', 'overdue_at' => '2026-10-20 18:00:00']);
    spendRequest($t->ana, RequestStatus::Released, '2026-09-10 18:00:00', ['amount_cents' => 500_00, 'released_cents' => 500_00, 'released_at' => '2026-11-14 05:59:00', 'overdue_at' => '2026-11-19 18:00:00']);
    spendRequest($t->caro, RequestStatus::Released, '2026-09-10 18:00:00', ['amount_cents' => 500_00, 'released_cents' => 500_00, 'released_at' => '2026-11-20 17:00:00', 'overdue_at' => '2026-12-01 05:30:00']);
}

it('draws the six months up to the period and the seven days up to today, and compares the month with the one before', function (): void {
    sixMonthsSpend();
    $none = ['count' => 0, 'amount' => '0.00'];

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('trends.months', [
                ['month' => '2026-06', 'approved' => ['count' => 1, 'amount' => '5.00'], 'proven' => $none, 'overdue' => $none],
                ['month' => '2026-07', 'approved' => $none, 'proven' => $none, 'overdue' => $none],
                ['month' => '2026-08', 'approved' => $none, 'proven' => $none, 'overdue' => $none],
                ['month' => '2026-09', 'approved' => ['count' => 3, 'amount' => '2000.00'], 'proven' => $none, 'overdue' => $none],
                ['month' => '2026-10', 'approved' => ['count' => 1, 'amount' => '2000.00'], 'proven' => ['count' => 1, 'amount' => '800.00'], 'overdue' => ['count' => 1, 'amount' => '1000.00']],
                ['month' => '2026-11', 'approved' => ['count' => 2, 'amount' => '3000.00'], 'proven' => ['count' => 1, 'amount' => '600.00'], 'overdue' => ['count' => 2, 'amount' => '1000.00']],
            ])
            ->where('trends.days', [
                ['day' => '2026-11-14', 'released' => ['count' => 1, 'amount' => '1000.00']],
                ['day' => '2026-11-15', 'released' => $none],
                ['day' => '2026-11-16', 'released' => $none],
                ['day' => '2026-11-17', 'released' => $none],
                ['day' => '2026-11-18', 'released' => $none],
                ['day' => '2026-11-19', 'released' => $none],
                ['day' => '2026-11-20', 'released' => ['count' => 1, 'amount' => '500.00']],
            ])
            // Approved up 50 %, proven down 25 %, one more advance gone overdue than in October.
            ->where('trends.change', ['approved' => 50, 'proven' => -25, 'overdue' => 1]));
});

it('narrows the trends by the filters, and compares only a whole month with one before it that had something', function (): void {
    sixMonthsSpend();

    // Beto alone: nothing approved in October, so no change to say; one advance gone overdue in October and none in November.
    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.index', [$this->tenant, 'person' => $this->beto->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('trends.months.5.approved', ['count' => 1, 'amount' => '2000.00'])
            ->where('trends.months.4.overdue', ['count' => 1, 'amount' => '1000.00'])
            ->where('trends.change', ['approved' => null, 'proven' => null, 'overdue' => -1]));

    // Half a month is not a month: the series are of whole months, so nothing is compared.
    $this->get(route('tenant.expenses.index', [$this->tenant, 'from' => '2026-11-01', 'to' => '2026-11-15']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('trends.months.5.month', '2026-11')
            ->where('trends.change', ['approved' => null, 'proven' => null, 'overdue' => null]));

    // October, whole: its six months end in October, against September.
    $this->get(route('tenant.expenses.index', [$this->tenant, 'from' => '2026-10-01', 'to' => '2026-10-31']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('trends.months.0.month', '2026-05')
            ->where('trends.months.5.month', '2026-10')
            ->where('trends.change', ['approved' => 0, 'proven' => null, 'overdue' => 1]));
});

it('splits what was proven by category to the cent of a percent, the fifth and the rest as «Otros»', function (int $categories, array $percents): void {
    $request = spendRequest($this->ana, RequestStatus::Settled, '2026-11-03 18:00:00', reimbursement: true);

    foreach (range(1, $categories) as $i) {
        spentLine($request, ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => "Categoría {$i}"]), $i * 100_00, '2026-11-04', LineStatus::Accepted);
    }

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('shares.rows', fn ($rows): bool => collect($rows)->map(fn (array $row): string => "{$row['name']} {$row['amount']} {$row['percent']}")->all() === $percents));
})->with([
    'five: all of them' => [5, ['Categoría 5 500.00 33.3', 'Categoría 4 400.00 26.7', 'Categoría 3 300.00 20.0', 'Categoría 2 200.00 13.3', 'Categoría 1 100.00 6.7']],
    'six: four and the rest' => [6, ['Categoría 6 600.00 28.6', 'Categoría 5 500.00 23.8', 'Categoría 4 400.00 19.0', 'Categoría 3 300.00 14.3', 'Otros 300.00 14.3']],
]);

it('counts of an overdue advance only what is still to be proven, not what was already accepted of it', function (): void {
    $overdue = spendRequest($this->beto, RequestStatus::InReview, '2026-11-04 18:00:00', ['amount_cents' => 3_000_00, 'released_cents' => 3_000_00, 'overdue_at' => '2026-11-19 18:00:00']);
    spentLine($overdue, $this->hotel, 1_000_25, '2026-11-05', LineStatus::Accepted);
    spentLine($overdue, $this->food, 500_00, '2026-11-06', LineStatus::Rejected, ['rejection_reason' => 'La foto no se lee.']);
    // Accepted for more than was given: nothing is left to prove, never a negative amount.
    $over = spendRequest($this->ana, RequestStatus::InReview, '2026-11-04 18:00:00', ['amount_cents' => 1_000_00, 'released_cents' => 1_000_00, 'overdue_at' => '2026-11-19 18:00:00']);
    spentLine($over, $this->hotel, 1_200_00, '2026-11-05', LineStatus::Accepted);
    spentLine($over, $this->food, 100_00, '2026-11-06', LineStatus::Rejected, ['rejection_reason' => 'La foto no se lee.']);

    $this->actingAs(memberOf($this->tenant, TenantRole::Accounting))->get(route('tenant.expenses.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page->where('summary.overdue', ['count' => 2, 'amount' => '1999.75']));
});

it('narrows every number by center, area, person, category and project together', function (array $query, array $approved, array $proven, int $toReturn, int $lines): void {
    novemberSpend();
    $ids = ['north' => $this->north->id, 'south' => $this->south->id, 'ops' => $this->ops->id, 'ana' => $this->ana->id, 'food' => $this->food->id, 'client' => $this->client->id];

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.index', [$this->tenant, ...array_map(fn (string $key): string => $ids[$key] ?? $key, $query)]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.approved', ['count' => $approved[0], 'amount' => $approved[1]])
            ->where('summary.proven', ['count' => $proven[0], 'amount' => $proven[1]])
            ->where('summary.toReturn.count', $toReturn)
            ->where('lines.total', $lines));
})->with([
    'a center and a category' => [['center' => 'south', 'category' => 'food'], [1, '250.75'], [1, '250.75'], 0, 1],
    'a person and a project' => [['person' => 'ana', 'project' => 'client'], [1, '1500.50'], [2, '1500.50'], 0, 2],
    'an area' => [['area' => 'ops'], [2, '3250.75'], [1, '250.75'], 1, 2],
    'a center' => [['center' => 'north'], [2, '2500.50'], [2, '1500.50'], 1, 3],
    'October' => [['from' => '2026-10-01', 'to' => '2026-10-31'], [1, '2000.00'], [1, '1200.00'], 1, 1],
]);

it('names what narrows it, and takes a filter it cannot read as no filter', function (): void {
    novemberSpend();

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.index', [$this->tenant, 'center' => $this->north->id, 'area' => $this->ops->id, 'person' => $this->caro->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.center', ['value' => $this->north->id, 'label' => 'Planta Norte'])
            ->where('filters.area', ['value' => $this->ops->id, 'label' => 'Operaciones'])
            ->where('filters.person', ['value' => $this->caro->id, 'label' => 'Caro Luz']));

    $this->get(route('tenant.expenses.index', [$this->tenant, 'from' => 'ayer', 'to' => '2026-02-30', 'center' => 'nope', 'category' => 'x', 'project' => '']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['from' => '2026-11-01', 'to' => '2026-11-30', 'center' => null, 'area' => null, 'person' => null, 'category' => null, 'project' => null])
            ->where('summary.proven.amount', '1751.25'));

    // A period backwards is the month.
    $this->get(route('tenant.expenses.index', [$this->tenant, 'from' => '2026-11-30', 'to' => '2026-11-01']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.from', '2026-11-01')->where('filters.to', '2026-11-30'));
});

it('leaves out of «Comprobado» what was accepted of a request later cancelled, for Humi too', function (): void {
    novemberSpend();
    // Ana's reimbursement with a receipt accepted and another rejected, which she cancelled.
    $cancelled = spendRequest($this->ana, RequestStatus::Cancelled, '2026-11-12 18:00:00', ['amount_cents' => 900_00], reimbursement: true);
    spentLine($cancelled, $this->hotel, 600_00, '2026-11-12', LineStatus::Accepted);
    spentLine($cancelled, $this->food, 300_00, '2026-11-12', LineStatus::Rejected, ['rejection_reason' => 'No es de la empresa.']);

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.proven', ['count' => 3, 'amount' => '1751.25'])
            ->where('groups.2.rows', fn ($rows): bool => collect($rows)->firstWhere('id', $this->ana->id)['amount'] === '1500.50'));

    $snapshot = resolve(CompanyExpenseOverview::class)->snapshot();
    expect($snapshot->monthProvenCents)->toBe(1_751_25)
        ->and(array_sum(array_column($snapshot->monthByCategory, 'cents')))->toBe(1_751_25);
});

// What the company paid with its card or its wallet is spending of the company (C-27), but never owed by the person.
it('counts what the company paid as proven, never against what is to return or overdue of an advance', function (): void {
    $toReturn = spendRequest($this->ana, RequestStatus::Approved, '2026-11-03 18:00:00', ['amount_cents' => 1_500_00, 'released_cents' => 1_500_00]);
    spentLine($toReturn, $this->food, 1_000_00, '2026-11-04', LineStatus::Accepted);
    spentLine($toReturn, $this->hotel, 2_000_00, '2026-11-04', LineStatus::Accepted, ['paid_with' => 'company_card']);
    $overdue = spendRequest($this->beto, RequestStatus::Released, '2026-11-03 18:00:00', ['amount_cents' => 900_00, 'released_cents' => 900_00, 'proof_due_on' => '2026-11-05', 'overdue_at' => '2026-11-06 12:00:00']);
    spentLine($overdue, $this->food, 900_00, '2026-11-04', LineStatus::Accepted, ['paid_with' => 'company_wallet']);

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.proven', ['count' => 3, 'amount' => '3900.00'])
            ->where('summary.toReturn', ['count' => 1, 'amount' => '500.00'])
            ->where('summary.overdue', ['count' => 1, 'amount' => '900.00']));

    $snapshot = resolve(CompanyExpenseOverview::class)->snapshot();
    expect($snapshot->toReturnCents)->toBe(500_00)->and($snapshot->overdueCents)->toBe(900_00);
});

it('counts a receipt accepted up to its cap for what was recognized: proven, not deductible, groups, shares, trends, what is owed, the CSV and Humi', function (): void {
    // Ana's advance of $1,500, its proof accepted: a meal of $1,245 for its cap of $1,000, and a taxi of $300.
    $advance = spendRequest($this->ana, RequestStatus::Approved, '2026-11-03 18:00:00', ['amount_cents' => 1_500_00, 'released_cents' => 1_500_00]);
    spentLine($advance, $this->food, 1_245_00, '2026-11-04', LineStatus::Accepted, ['accepted_cents' => 1_000_00, 'exceeds_policy' => true]);
    spentLine($advance, $this->hotel, 300_00, '2026-11-05', LineStatus::Accepted);
    // A receipt still to review counts for nothing.
    spentLine(spendRequest($this->beto, RequestStatus::InReview, '2026-11-06 18:00:00', ['amount_cents' => 900_00, 'released_cents' => 900_00]), $this->food, 900_00, '2026-11-07', LineStatus::Pending);
    $owner = ownerOf($this->tenant);

    $this->actingAs($owner)->get(route('tenant.expenses.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.proven', ['count' => 2, 'amount' => '1300.00'])
            ->where('summary.nonDeductible', '1300.00')
            ->where('summary.toReturn', ['count' => 1, 'amount' => '200.00'])
            ->where('groups.2.rows', fn ($rows): bool => collect($rows)->firstWhere('id', $this->ana->id)['amount'] === '1300.00')
            ->where('shares.total', '1300.00')
            ->where('trends.months.5.proven', ['count' => 2, 'amount' => '1300.00']));

    $snapshot = resolve(CompanyExpenseOverview::class)->snapshot();
    expect($snapshot->monthProvenCents)->toBe(1_300_00)
        ->and($snapshot->toReturnCents)->toBe(200_00)
        ->and(array_column($snapshot->monthByCategory, 'cents', 'category'))->toBe(['Comidas' => 1_000_00, 'Hospedaje' => 300_00]);

    $csv = $this->actingAs($owner)->get(route('tenant.expenses.export', $this->tenant))->streamedContent();
    expect($csv)->toContain('2026-11-04,Ana Solís,Planta Norte,Ventas,Comidas,,1245.00,Aceptado,1000.00,Su dinero o el anticipo,No,Sí,,,')
        ->and($csv)->toContain('2026-11-07,Beto Ruiz,Planta Sur,Operaciones,Comidas,,900.00,Por revisar,,Su dinero o el anticipo,No,No,,,');
});

it('never counts another company, not even narrowed by its ids', function (): void {
    novemberSpend();
    $other = ExpenseRequest::query()->withoutGlobalScopes()->where('tenant_id', '!=', $this->tenant->id)->sole();

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.index', [$this->tenant, 'person' => $other->employee_id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.person', null)
            ->where('summary.proven.amount', '1751.25'));
});

it('says when nothing matches, a company without requests has none, and no accepted spend has no percent', function (): void {
    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('hasRequests', false)
            ->where('summary.proven', ['count' => 0, 'amount' => '0.00'])
            ->where('summary.nonDeductiblePercent', null)
            ->where('summary.provenPercent', null)
            ->where('shares', ['total' => '0.00', 'rows' => []])
            ->where('trends.change', ['approved' => null, 'proven' => null, 'overdue' => 0])
            ->where('groups.0.rows', [])
            ->where('lines.total', 0));
});

it('keeps the same queries with one line and with two hundred of many people, categories and projects', function (int $lines): void {
    $people = Employee::factory()->count(min($lines, 40))->create(['tenant_id' => $this->tenant->id]);
    $categories = ExpenseCategory::factory()->count(min($lines, 10))->create(['tenant_id' => $this->tenant->id]);
    $projects = ExpenseProject::factory()->count(min($lines, 10))->create(['tenant_id' => $this->tenant->id]);

    foreach (range(0, $lines - 1) as $i) {
        $request = spendRequest($people[$i % $people->count()], RequestStatus::Settled, '2026-11-03 18:00:00', ['project_id' => $projects[$i % $projects->count()]->id], reimbursement: true);
        spentLine($request, $categories[$i % $categories->count()], 100_00, '2026-11-04', LineStatus::Accepted);
    }

    $this->actingAs(ownerOf($this->tenant));
    $this->expectsDatabaseQueryCount(EXPENSES_DASHBOARD_QUERIES);

    $this->get(route('tenant.expenses.index', $this->tenant))->assertOk()->assertInertia(fn (Assert $page) => $page->where('lines.total', $lines));
})->with([1, 200]);

it('exports the lines of the period as a CSV for Excel, with the same filters, and keeps it in the audit trail', function (): void {
    novemberSpend();
    $this->actingAs(ownerOf($this->tenant));

    $response = $this->get(route('tenant.expenses.export', [$this->tenant, 'center' => $this->north->id, 'project' => $this->client->id, 'category' => 'x']))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertDownload('gastos-2026-11-01-2026-11-30.csv');
    $lines = explode("\n", rtrim($response->streamedContent(), "\n"));

    expect($lines[0])->toBe("\u{FEFF}Fecha,Persona,Centro de trabajo,Área,Categoría,Proyecto,Monto (MXN),Estado,Aceptado (MXN),Forma de pago,Deducible,Excede la política,Por qué se pasó,SAT,Solicitud")
        ->and($lines)->toHaveCount(3)
        ->and($lines[1])->toStartWith('2026-11-03,Ana Solís,Planta Norte,Ventas,Comidas,Cliente Acme,500.25,Aceptado,500.25,Su dinero o el anticipo,No,Sí,,,')
        ->and($lines[2])->toStartWith('2026-11-02,Ana Solís,Planta Norte,Ventas,Hospedaje,Cliente Acme,1000.25,Aceptado,1000.25,Su dinero o el anticipo,Sí,No,,Cancelada en el SAT,');

    $entry = AuditEntry::query()->sole();
    expect($entry->event)->toBe('expenses.exported')
        ->and($entry->metadata)->toEqual(['from' => '2026-11-01', 'to' => '2026-11-30', 'work_center_id' => $this->north->id, 'area_id' => null, 'employee_id' => null, 'category_id' => null, 'project_id' => $this->client->id]);
});

it('says in the CSV how each expense was paid, the company wallet to reconcile with its statement', function (): void {
    $advance = spendRequest($this->ana, RequestStatus::InReview, '2026-11-03 18:00:00', ['released_cents' => 3_000_00]);
    spentLine($advance, $this->hotel, 2_000_00, '2026-11-04', LineStatus::Accepted, ['paid_with' => 'company_card']);
    spentLine($advance, $this->food, 600_00, '2026-11-05', LineStatus::Pending, ['paid_with' => 'company_wallet']);

    $csv = $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.export', $this->tenant))->streamedContent();

    expect($csv)->toContain(',2000.00,Aceptado,2000.00,Tarjeta de la empresa,No,')
        ->and($csv)->toContain(',600.00,Por revisar,,Monedero de la empresa: concíliese con el estado de cuenta,No,');
});

it('says in the CSV the state of each receipt and what the SAT answered of its invoice', function (LineStatus $status, SatStatus $sat, string $state, string $said): void {
    $request = spendRequest($this->ana, RequestStatus::InReview, '2026-11-03 18:00:00', reimbursement: true);
    spentLine($request, $this->food, 100_00, '2026-11-04', $status, ['sat_status' => $sat, 'rejection_reason' => $status === LineStatus::Rejected ? 'La factura es de otra fecha.' : null]);

    $csv = $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.export', $this->tenant))->streamedContent();
    $row = str_getcsv(explode("\n", $csv)[1], ',', '"', '');

    expect([$row[7], $row[13]])->toBe([$state, $said]);
})->with([
    'to review, the SAT still asked' => [LineStatus::Pending, SatStatus::Pending, 'Por revisar', 'Consultando al SAT'],
    'accepted, in force' => [LineStatus::Accepted, SatStatus::Valid, 'Aceptado', 'Vigente en el SAT'],
    'rejected, cancelled' => [LineStatus::Rejected, SatStatus::Cancelled, 'Rechazado', 'Cancelada en el SAT'],
    'to review, unknown to the SAT' => [LineStatus::Pending, SatStatus::NotFound, 'Por revisar', 'No está en el SAT'],
    'to review, the SAT did not answer' => [LineStatus::Pending, SatStatus::Unavailable, 'Por revisar', 'El SAT no respondió'],
]);

it('never lets a name run as a formula in the spreadsheet', function (): void {
    $this->ana->forceFill(['name' => '=HYPERLINK("http://x","clic")'])->save();
    $request = spendRequest($this->ana, RequestStatus::Approved, '2026-11-03 18:00:00', reimbursement: true);
    spentLine($request, $this->food, 10_00, '2026-11-03', LineStatus::Accepted);

    $content = $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.export', $this->tenant))->streamedContent();

    expect($content)->toContain(',"\'=HYPERLINK(""http://x"",""clic"")",');
});

it('exports why an expense went past the policy, never as a formula', function (): void {
    $request = spendRequest($this->ana, RequestStatus::Approved, '2026-11-03 18:00:00', reimbursement: true);
    spentLine($request, $this->food, 10_00, '2026-11-03', LineStatus::Accepted, ['exceeds_policy' => true, 'overrun_reason' => '=Cena con el cliente, sin otra opción']);

    $content = $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.export', $this->tenant))->streamedContent();

    expect($content)->toContain(',No,Sí,"\'=Cena con el cliente, sin otra opción",');
});

it('lets only whoever manages Gastos export: who only views or decides gets a 403', function (TenantRole $role): void {
    expect(RoutePermissions::for('tenant.expenses.export'))->toBe('manage-expenses');

    $this->actingAs(memberOf($this->tenant, $role))->get(route('tenant.expenses.export', $this->tenant))->assertForbidden();

    expect(AuditEntry::query()->count())->toBe(0);
})->with([TenantRole::Viewer, TenantRole::Accounting]);

it('keeps apart two people of the same name in the groups', function (): void {
    $juans = [];

    foreach ([200_00, 300_00] as $cents) {
        $juans[] = $juan = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Juan Pérez', 'work_center_id' => $this->north->id, 'area_id' => $this->sales->id]);
        spentLine(spendRequest($juan, RequestStatus::Settled, '2026-11-03 18:00:00', reimbursement: true), $this->food, $cents, '2026-11-04', LineStatus::Accepted);
    }

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('groups.2.rows', [
                ['id' => $juans[1]->id, 'name' => 'Juan Pérez', 'amount' => '300.00', 'count' => 1],
                ['id' => $juans[0]->id, 'name' => 'Juan Pérez', 'amount' => '200.00', 'count' => 1],
            ]));
});

it('approves by the day in Mexico City: the first and last minutes of the month by its clock', function (): void {
    // 31 October and 1 December in Mexico City: outside November.
    spendRequest($this->ana, RequestStatus::Settled, '2026-11-01 05:30:00', ['amount_cents' => 1_00], reimbursement: true);
    spendRequest($this->ana, RequestStatus::Settled, '2026-12-01 06:00:00', ['amount_cents' => 2_00], reimbursement: true);
    // 1 November at midnight and 30 November at 23:30 in Mexico City: inside.
    spendRequest($this->ana, RequestStatus::Settled, '2026-11-01 06:00:00', ['amount_cents' => 10_00], reimbursement: true);
    spendRequest($this->ana, RequestStatus::Settled, '2026-12-01 05:30:00', ['amount_cents' => 20_00], reimbursement: true);

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page->where('summary.approved', ['count' => 2, 'amount' => '30.00']));
});

it('shows the five largest of each group and fifteen lines a page', function (): void {
    $request = spendRequest($this->ana, RequestStatus::Settled, '2026-11-03 18:00:00', reimbursement: true);

    foreach (range(1, 6) as $i) {
        $category = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => "Categoría {$i}"]);
        spentLine($request, $category, $i * 100_00, '2026-11-04', LineStatus::Accepted);
    }

    foreach (range(1, 10) as $i) {
        spentLine($request, $this->food, 1_00, '2026-11-05', LineStatus::Pending);
    }

    expect(DashboardPages::TOP)->toBe(5)->and(DashboardPages::PER_PAGE)->toBe(15);

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.expenses.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->has('groups.3.rows', 5)
            ->where('groups.3.rows.0.name', 'Categoría 6')
            ->where('groups.3.rows.4.name', 'Categoría 2')
            ->where('lines.total', 16)
            ->where('lines.per_page', 15)
            ->has('lines.data', 15));
});

it('finds for the filter by person only who asked for expenses, deactivated ones included', function (): void {
    spendRequest($this->ana, RequestStatus::Settled, '2026-11-03 18:00:00', reimbursement: true);
    $this->ana->forceFill(['deactivated_at' => now()])->save();

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(route('tenant.expenses.people.search', [$this->tenant, 'q' => '']))
        ->assertOk()
        ->assertExactJson([['value' => $this->ana->id, 'label' => 'Ana Solís']]);
});
