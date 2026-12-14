<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\CenterRequests;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\RequestPages;
use App\Modules\Expenses\Support\ReviewTaxes;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\Tenancy\Support\RoutePermissions;
use App\Support\Mxn;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

mutates(RequestPages::class, CenterRequests::class, ReviewTaxes::class);

// The session and the company (platform roles, company, membership, roles and permissions), the page and its count, once
// for the whole page the people of its rows and their areas, the counts by status and of the overdue, and the company switcher.
const EXPENSES_REQUESTS_QUERIES = 15;

// The same, then the request, its project, its approvals, its people and their areas, the members of the company (whether
// whoever looks asked for it, and who decided), the people with their email, what was spent (for its balance), the center
// of the person and its company, its lines and their categories, for the review the policies and the person's place in them,
// and what accounting undid of it and its term to undo (C-29).
const EXPENSES_REQUEST_QUERIES = 28;

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    // Thursday 5 November 2026, noon in Mexico City.
    $this->travelTo('2026-11-05 18:00:00');
    Queue::fake();
    $this->boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beto Ruiz']);
    $this->ana = Employee::factory()->reportingTo($this->boss)->create(['name' => 'Ana Solís', 'email' => 'ana@acme.test']);
    $this->caro = Employee::factory()->reportingTo($this->boss)->create(['name' => 'Caro Luz']);
    $this->carla = accountantOf($this->tenant);
    $this->hotel = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hospedaje']);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function panelRequest(Employee $person, RequestStatus $status, array $attributes = []): ExpenseRequest
{
    return ExpenseRequest::factory()->state(['approver_employee_id' => $person->manager_id])->status($status)->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, ...$attributes]);
}

it('lets whoever views expenses read the requests, and only accounting or the owner decide', function (): void {
    expect(RoutePermissions::for('tenant.expenses.requests.index'))->toBe('view-expenses')
        ->and(RoutePermissions::for('tenant.expenses.requests.show'))->toBe('view-expenses')
        ->and(RoutePermissions::for('tenant.expenses.requests.release'))->toBe('approve-expenses-accounting')
        ->and(RoutePermissions::for('tenant.expenses.requests.reject'))->toBe('approve-expenses-accounting')
        ->and(RoutePermissions::for('tenant.expenses.settings.show'))->toBe('manage-expenses');
});

it('opens on what waits to be released, the oldest first, with how many each tab holds', function (): void {
    $older = panelRequest($this->ana, RequestStatus::AwaitingAccounting, ['created_at' => '2026-11-02 18:00:00', 'amount_cents' => 4_200_50]);
    $newer = panelRequest($this->caro, RequestStatus::AwaitingAccounting, ['created_at' => '2026-11-04 18:00:00']);
    ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    panelRequest($this->ana, RequestStatus::Released, ['overdue_at' => '2026-11-04 18:00:00']);
    panelRequest($this->ana, RequestStatus::AwaitingManager);
    // Another company's: never here.
    ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create();

    $this->actingAs($this->carla);
    $this->expectsDatabaseQueryCount(EXPENSES_REQUESTS_QUERIES);

    $this->get(route('tenant.expenses.requests.index', $this->tenant))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/requests')
            ->where('tab', 'release')
            ->where('q', '')
            ->where('counts', ['open' => 6, 'release' => 2, 'review' => 1, 'pay' => 1, 'overdue' => 1, 'all' => 6])
            ->where('requests.total', 2)
            ->where('requests.per_page', 15)
            ->where('requests.data.0', ['id' => $older->id, 'name' => 'Ana Solís', 'kindLabel' => 'Anticipo', 'amount' => '4200.50', 'status' => 'awaiting_accounting', 'statusLabel' => 'Con contabilidad', 'startsOn' => '2026-11-09', 'endsOn' => '2026-11-11', 'askedOn' => '2026-11-02', 'proofDueOn' => null, 'toPay' => null])
            ->where('requests.data.1.id', $newer->id));
});

// What is paid of a reimbursement is what was accepted of it (ProofClosing::toPay), never what it asked for.
it('says what is paid of an approved reimbursement, less what was left to the person, in its row and when it is opened', function (): void {
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'amount_cents' => 7_157_20]);
    $line = fn (int $cents, ?int $accepted) => ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->hotel->id, 'amount_cents' => $cents, 'accepted_cents' => $accepted, 'status' => LineStatus::Accepted, 'photo_path' => 'receipts/p.jpg']);
    $line(1_600_00, 1_500_00);
    $line(1_000_00, null);
    $line(4_557_20, 2_500_00);
    // Another reimbursement waiting for its review, and an advance waiting for its return: nothing is paid of them yet.
    $review = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'created_at' => now()->addMinute()]);
    $owing = panelRequest($this->caro, RequestStatus::Approved, ['released_cents' => 4_200_00, 'released_at' => now(), 'proof_due_on' => '2026-11-25', 'created_at' => now()->addMinutes(2)]);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page->where('request.amount', '7157.20')->where('request.toPay', '5000.00'));
    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $owing]))
        ->assertInertia(fn (Assert $page) => $page->where('request.toPay', null));
    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => 'review']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.data.0.id', $review->id)->where('requests.data.0.toPay', null));

    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => 'pay']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('requests.data.0.id', $request->id)
            ->where('requests.data.0.amount', '7157.20')
            ->where('requests.data.0.toPay', '5000.00')
            ->where('requests.data.1.id', $owing->id)
            ->where('requests.data.1.toPay', null));
});

it('reads what is paid of each reimbursement of the page with the page, never one query per row', function (): void {
    foreach (range(1, 3) as $minutes) {
        $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'created_at' => now()->addMinutes($minutes)]);
        ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->hotel->id, 'amount_cents' => 4_200_00, 'accepted_cents' => 4_000_00 - $minutes, 'status' => LineStatus::Accepted]);
    }
    $this->actingAs($this->carla);
    $this->expectsDatabaseQueryCount(EXPENSES_REQUESTS_QUERIES);

    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => 'pay']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.data', fn ($rows): bool => collect($rows)->pluck('toPay')->all() === ['3999.99', '3999.98', '3999.97']));
});

it('offers looking an invoice up by its folio only to accounting and the owner', function (TenantRole $role, bool $offered): void {
    $this->actingAs($role === TenantRole::Accounting ? $this->carla : memberOf($this->tenant, $role))
        ->get(route('tenant.expenses.requests.index', $this->tenant))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canFindInvoice', $offered));
})->with([
    'accounting' => [TenantRole::Accounting, true],
    'the owner' => [TenantRole::Owner, true],
    'whoever only views' => [TenantRole::Viewer, false],
]);

// Whether an overdue advance in review waits on the person is read with the page, never one query per row.
it('reads «Vencido» of many overdue advances in review waiting on the person in the same queries', function (string $tab, int $total): void {
    foreach ([$this->ana, $this->caro, $this->ana] as $person) {
        $advance = panelRequest($person, RequestStatus::InReview, ['released_cents' => 1_000_00, 'overdue_at' => '2026-11-04 18:00:00']);
        ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'status' => LineStatus::Rejected, 'rejection_reason' => 'No es de este viaje.']);
    }
    // One with a receipt replaced, for accounting to review again: not waiting on the person, so in review, not overdue.
    $replaced = panelRequest($this->caro, RequestStatus::InReview, ['released_cents' => 1_000_00, 'overdue_at' => '2026-11-04 18:00:00']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $replaced->id, 'status' => LineStatus::Rejected, 'rejection_reason' => 'No es de este viaje.']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $replaced->id]);

    $labels = [...array_fill_keys(ExpenseRequest::query()->whereKeyNot($replaced->id)->pluck('id')->all(), 'Vencido'), $replaced->id => 'En revisión'];

    $this->actingAs($this->carla);
    $this->expectsDatabaseQueryCount(EXPENSES_REQUESTS_QUERIES);

    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => $tab]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('requests.total', $total)
            ->where('requests.data', fn ($rows): bool => collect($rows)->mapWithKeys(fn (array $row): array => [$row['id'] => $row['statusLabel']])->sortKeys()->all()
                === collect($labels)->only(collect($rows)->pluck('id')->all())->sortKeys()->all()));
})->with(['overdue' => ['overdue', 3], 'all' => ['all', 4]]);

it('shows each tab what it holds, and an unknown tab as the first', function (string $tab, string $shown, int $total): void {
    panelRequest($this->ana, RequestStatus::AwaitingAccounting);
    ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    panelRequest($this->ana, RequestStatus::Released, ['overdue_at' => '2026-11-04 18:00:00']);
    panelRequest($this->ana, RequestStatus::Released, ['overdue_at' => '2026-11-04 18:00:00', 'overdue_resolution' => 'returned']);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => $tab]))
        ->assertInertia(fn (Assert $page) => $page->where('tab', $shown)->where('requests.total', $total));
})->with([
    'review' => ['review', 'review', 1],
    'overdue, unresolved only' => ['overdue', 'overdue', 1],
    'all' => ['all', 'all', 4],
    'unknown' => ['nope', 'release', 1],
]);

// C-22's open requests, the same that keep Gastos on in a center: with a manager or accounting, given, in review, to pay or return.
it('holds in «Abiertas» every request not closed yet, newest first, with its count, by name and by center', function (): void {
    $office = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas']);
    $this->ana->update(['work_center_id' => $office->id]);
    $open = array_map(fn (RequestStatus $status): ExpenseRequest => panelRequest($this->ana, $status, ['created_at' => '2026-11-01 18:00:00']), RequestStatus::open());
    $newest = panelRequest($this->caro, RequestStatus::AwaitingManager, ['created_at' => '2026-11-04 20:00:00']);
    foreach ([RequestStatus::Settled, RequestStatus::Rejected, RequestStatus::Cancelled] as $closed) {
        panelRequest($this->ana, $closed);
    }

    $this->actingAs($this->carla);

    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => 'open', 'center' => $office->id]))
        ->assertInertia(fn (Assert $page) => $page->where('counts.open', 5)->where('requests.total', 5)
            ->where('requests.data', fn ($rows): bool => collect($rows)->pluck('id')->sort()->values()->all() === collect($open)->pluck('id')->sort()->values()->all()));

    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => 'open', 'q' => 'caro']))
        ->assertInertia(fn (Assert $page) => $page->where('counts.open', 1)->where('requests.data.0.id', $newest->id));

    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => 'open']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'open')
            ->where('counts.open', 6)
            ->where('counts.all', 9)
            ->where('requests.total', 6)
            ->where('requests.data.0.id', $newest->id)
            ->where('requests.data', fn ($rows): bool => collect($rows)->every(fn (array $row): bool => in_array($row['status'], array_map(fn (RequestStatus $status): string => $status->value, RequestStatus::open()), true))));
});

it('takes out of «Vencidos» an overdue advance whose proof was sent late: it is in review', function (): void {
    panelRequest($this->ana, RequestStatus::InReview, ['overdue_at' => '2026-11-04 18:00:00']);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => 'overdue']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 0)->where('counts.overdue', 0)->where('counts.review', 1));
});

it('finds by the name of who asked, and the counts follow the search', function (): void {
    panelRequest($this->ana, RequestStatus::AwaitingAccounting);
    panelRequest($this->caro, RequestStatus::AwaitingAccounting);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.index', [$this->tenant, 'q' => 'caro']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('q', 'caro')
            ->where('counts.release', 1)
            ->where('requests.data.0.name', 'Caro Luz'));
});

it('narrows to the people of one work center, with the search, and ignores a center that is not of the company', function (): void {
    $office = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas']);
    $this->ana->update(['work_center_id' => $office->id]);
    $mine = panelRequest($this->ana, RequestStatus::AwaitingAccounting);
    panelRequest($this->ana, RequestStatus::Settled);
    panelRequest($this->caro, RequestStatus::AwaitingAccounting);
    $this->actingAs($this->carla);

    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'center' => $office->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('center', ['value' => $office->id, 'label' => 'Oficinas'])
            ->where('counts', ['open' => 1, 'release' => 1, 'review' => 0, 'pay' => 0, 'overdue' => 0, 'all' => 2])
            ->where('requests.total', 1)
            ->where('requests.data.0.id', $mine->id));

    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'center' => $office->id, 'q' => 'caro']))
        ->assertInertia(fn (Assert $page) => $page->where('counts.all', 0)->where('requests.total', 0));

    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'center' => WorkCenter::factory()->create()->id]))
        ->assertInertia(fn (Assert $page) => $page->where('center', null)->where('counts.all', 3));

    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'center' => 'no-es-un-id']))
        ->assertInertia(fn (Assert $page) => $page->where('center', null)->where('counts.all', 3));
});

it('opens a request with who had it, what each one decided, its lines and what the SAT said', function (): void {
    $project = ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Cliente Norte']);
    $request = panelRequest($this->ana, RequestStatus::AwaitingAccounting, ['project_id' => $project->id, 'created_at' => '2026-11-02 18:00:00']);
    $approval = ExpenseApproval::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'approver_employee_id' => $this->boss->id, 'decided_at' => '2026-11-03 18:00:00']);
    $line = ExpenseLine::factory()->invoiced('6f0c6a40-1b7e-4b47-9a52-3d1e2f9a8c11')->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->hotel->id, 'amount_cents' => 4_200_00, 'exceeds_policy' => true, 'sat_status' => SatStatus::NotFound]);

    $center = WorkCenter::query()->findOrFail($this->ana->work_center_id)->name;
    $area = $this->ana->area->name;
    $this->actingAs($this->carla);
    $this->expectsDatabaseQueryCount(EXPENSES_REQUEST_QUERIES);

    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/request')
            ->where('request', [
                'id' => $request->id, 'name' => 'Ana Solís', 'kind' => 'advance', 'kindLabel' => 'Anticipo', 'status' => 'awaiting_accounting', 'statusLabel' => 'Con contabilidad',
                'reason' => 'Visita a la planta de Monterrey', 'project' => 'Cliente Norte', 'startsOn' => '2026-11-09', 'endsOn' => '2026-11-11', 'askedOn' => '2026-11-02',
                'amount' => '4200.00', 'released' => null, 'proofDueOn' => null, 'approver' => null, 'level' => 1, 'levels' => 1,
                'proven' => null, 'owed' => null, 'returned' => null, 'shortfall' => null, 'parentId' => null, 'overdueResolution' => null,
                'releasedOn' => null, 'center' => $center, 'area' => $area, 'settledOn' => null, 'overdue' => false, 'toPay' => null,
            ])
            ->where('approvals', [['id' => $approval->id, 'step' => 'Nivel 1', 'who' => 'Beto Ruiz', 'decision' => 'approved', 'decisionLabel' => 'Aprobó', 'decidedOn' => '2026-11-03', 'reason' => null, 'undone' => false]])
            ->where('lines.0.id', $line->id)
            ->where('lines.0.exceedsPolicy', true)
            ->where('lines.0.sat', 'not_found')
            ->where('canDecide', true)
            ->where('ownRequest', false));
});

it('shows whoever decides the total of an invoice above its line, never when the line claims all of it or has no invoice', function (): void {
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $part = ExpenseLine::factory()->invoiced('6f0c6a40-1b7e-4b47-9a52-3d1e2f9a8c11')->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->hotel->id, 'amount_cents' => 4_200_00, 'created_at' => '2026-11-10 18:00:00']);
    $whole = ExpenseLine::factory()->invoiced('7a1d7b51-2c8f-4c58-8b63-4e2f3a0b9d22')->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->hotel->id, 'amount_cents' => 10_403_20, 'created_at' => '2026-11-10 18:01:00']);
    $photo = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->hotel->id, 'amount_cents' => 100_00, 'photo_path' => 'receipts/taxi.jpg', 'created_at' => '2026-11-10 18:02:00']);

    $this->actingAs($this->carla)
        ->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines.0.id', $part->id)
            ->where('lines.0.invoiceTotal', '10403.20')
            ->where('lines.1.id', $whole->id)
            ->where('lines.1.invoiceTotal', null)
            ->where('lines.2.id', $photo->id)
            ->where('lines.2.invoiceTotal', null));
});

it('names accounting and the owner in the approvals by who decided', function (): void {
    $owner = ownerOf($this->tenant);
    $owner->forceFill(['name' => 'Olga Dueña'])->save();
    $request = panelRequest($this->ana, RequestStatus::Rejected);
    ExpenseApproval::query()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'decided_by_user_id' => $owner->id, 'decision' => ApprovalDecision::Rejected, 'reason' => 'Gasto personal', 'decided_at' => now()]);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('approvals.0.step', 'Contabilidad')
            ->where('approvals.0.who', 'Olga Dueña')
            ->where('approvals.0.decisionLabel', 'Rechazó')
            ->where('approvals.0.reason', 'Gasto personal')
            ->where('canDecide', false));
});

it('lets whoever only views read a request without deciding it', function (): void {
    $request = panelRequest($this->ana, RequestStatus::AwaitingAccounting);

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canDecide', false));
});

it('tells an accountant a request they asked for is not theirs to decide', function (): void {
    $this->carla->forceFill(['email' => 'ana@acme.test'])->save();
    $request = panelRequest($this->ana, RequestStatus::AwaitingAccounting);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page->where('canDecide', false)->where('ownRequest', true));
    $this->post(route('tenant.expenses.requests.release', [$this->tenant, $request]))->assertForbidden();

    expect($request->refresh()->status)->toBe(RequestStatus::AwaitingAccounting);
});

it('releases from the panel and says so', function (): void {
    $request = panelRequest($this->ana, RequestStatus::AwaitingAccounting);

    $this->actingAs($this->carla)->post(route('tenant.expenses.requests.release', [$this->tenant, $request]))
        ->assertRedirect(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Anticipo liberado.']);

    expect($request->refresh()->status)->toBe(RequestStatus::Released)
        ->and(AuditEntry::query()->sole()->event)->toBe('expenses.advance_released');
});

it('releases from the panel the amount accounting typed, or all that was approved when it typed none', function (array $form, ?int $released): void {
    $request = panelRequest($this->ana, RequestStatus::AwaitingAccounting);
    $response = $this->actingAs($this->carla)->post(route('tenant.expenses.requests.release', [$this->tenant, $request]), $form);

    $released === null ? $response->assertSessionHasErrors('amount') : $response->assertSessionHasNoErrors();
    expect($request->refresh()->released_cents)->toBe($released);
})->with([
    'none typed' => [[], 4_200_00],
    'empty' => [['amount' => ''], 4_200_00],
    'less' => [['amount' => '3000.50'], 3_000_50],
    'not an amount' => [['amount' => 'tres mil'], null],
    'more than approved' => [['amount' => '4200.01'], null],
    'zero' => [['amount' => '0'], null],
]);

it('keeps the owner deciding in place of accounting in the audit trail', function (): void {
    $request = panelRequest($this->ana, RequestStatus::AwaitingAccounting);

    $this->actingAs(inRoster(ownerOf($this->tenant), $this->tenant))->post(route('tenant.expenses.requests.reject', [$this->tenant, $request]), ['reason' => 'Sin presupuesto este mes.'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Solicitud rechazada.']);

    expect($request->refresh()->status)->toBe(RequestStatus::Rejected)
        ->and(AuditEntry::query()->sole()->event)->toBe('expenses.decided_by_owner');
});

it('rejects only with a reason', function (): void {
    $request = panelRequest($this->ana, RequestStatus::AwaitingAccounting);

    $this->actingAs($this->carla)->post(route('tenant.expenses.requests.reject', [$this->tenant, $request]), ['reason' => ''])->assertSessionHasErrors('reason');

    expect($request->refresh()->status)->toBe(RequestStatus::AwaitingAccounting);
});

it('refuses to reject a whole reimbursement', function (): void {
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    $this->actingAs($this->carla)->post(route('tenant.expenses.requests.reject', [$this->tenant, $request]), ['reason' => 'Sin presupuesto este mes.'])
        ->assertSessionHasErrors(['request' => 'Un reembolso no se rechaza completo: rechaza sus comprobantes uno por uno.']);

    expect($request->refresh()->status)->toBe(RequestStatus::InReview);
});

it('tells the second accountant it was already resolved', function (): void {
    $request = panelRequest($this->ana, RequestStatus::Released);

    $this->actingAs($this->carla)->post(route('tenant.expenses.requests.release', [$this->tenant, $request]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Ya se resolvió.']);
});

it('keeps whoever only views or manages Gastos from deciding', function (TenantRole $role): void {
    $request = panelRequest($this->ana, RequestStatus::AwaitingAccounting);

    $this->actingAs(memberOf($this->tenant, $role))->post(route('tenant.expenses.requests.release', [$this->tenant, $request]))->assertForbidden();

    expect($request->refresh()->status)->toBe(RequestStatus::AwaitingAccounting);
})->with([TenantRole::Viewer, TenantRole::Hr]);

it('answers 404 to a request of another company, to read it or to decide it', function (): void {
    $other = ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create();

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $other->id]))->assertNotFound();
    $this->post(route('tenant.expenses.requests.release', [$this->tenant, $other->id]))->assertNotFound();

    expect(ExpenseRequest::query()->withoutGlobalScopes()->findOrFail($other->id)->status)->toBe(RequestStatus::AwaitingAccounting);
});

it('refuses an accountant their own request before reading what they sent', function (): void {
    $this->carla->forceFill(['email' => 'ana@acme.test'])->save();
    $request = panelRequest($this->ana, RequestStatus::AwaitingAccounting);

    $this->actingAs($this->carla)->post(route('tenant.expenses.requests.reject', [$this->tenant, $request]), ['reason' => ''])->assertForbidden();

    expect($request->refresh()->status)->toBe(RequestStatus::AwaitingAccounting);
});

// The review of what was spent, receipt by receipt, and paying an approved reimbursement.

/** A reimbursement of Ana in review, with a hotel of $3,000 still to review. */
function inPanelReview(): array
{
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => 3_000_00]);
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $request->id, 'category_id' => test()->hotel->id, 'amount_cents' => 3_000_00, 'photo_path' => 'receipts/hotel.jpg']);

    return [$request, $line];
}

it('gives the review where the person works, when the advance was given, today, its balance and each receipt\'s cap and what it may be accepted for', function (): void {
    $center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Querétaro']);
    $this->ana->forceFill(['work_center_id' => $center->id])->save();
    $meals = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Alimentos']);
    $policy = App\Modules\Expenses\Models\ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 800_00]);
    App\Modules\Expenses\Models\ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $meals->id, 'max_cents' => 1_500_00]);
    $advance = panelRequest($this->ana, RequestStatus::InReview, ['amount_cents' => 12_000_00, 'released_cents' => 12_000_00, 'released_at' => '2026-11-03 18:00:00']);
    $hotel = ExpenseLine::factory()->invoiced('6f1c2d8a-5b0e-4c1f-9a7e-3d2b1c0fa92e')->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id, 'amount_cents' => 7_968_28, 'status' => LineStatus::Accepted, 'sat_status' => SatStatus::Valid, 'sat_checked_at' => '2026-11-04 16:14:00', 'created_at' => '2026-11-04 18:00:00']);
    $dinner = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $meals->id, 'amount_cents' => 1_045_00, 'photo_path' => 'receipts/ticket.jpg', 'exceeds_policy' => true, 'created_at' => '2026-11-04 18:01:00']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $meals->id, 'amount_cents' => 1_245_00, 'accepted_cents' => 800_00, 'status' => LineStatus::Accepted, 'photo_path' => 'receipts/b.jpg', 'created_at' => '2026-11-04 18:02:00']);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id, 'amount_cents' => 2_919_92, 'photo_path' => 'receipts/c.jpg', 'created_at' => '2026-11-04 18:03:00']);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('request.center', 'Oficinas Querétaro')
            ->where('request.area', $this->ana->area->name)
            ->where('request.releasedOn', '2026-11-03')
            ->where('today', '2026-11-05')
            ->where('balance', ['base' => '12000.00', 'accepted' => '8768.28', 'pending' => '3964.92', 'rest' => '733.20', 'short' => true, 'company' => null, 'reviewed' => 2, 'count' => 4])
            ->where('lines.0.invoice', ['issuer' => null, 'rfc' => 'AAA010101AAA', 'uuid' => '6F1C2D8A-5B0E-4C1F-9A7E-3D2B1C0FA92E', 'total' => '10403.20'])
            ->where('lines.0.satCheckedAt', '2026-11-04T10:14:00-06:00')
            ->where('lines.0.cap', null)
            ->where('lines.0.upToCap', null)
            ->where('lines.0.accepted', null)
            ->where('lines.1.id', $dinner->id)
            // Without invoice, the lower cap: the one without invoice.
            ->where('lines.1.cap', '800.00')
            ->where('lines.1.upToCap', '800.00')
            ->where('lines.2.accepted', '800.00')
            ->where('lines.2.upToCap', null)
            // A photo of a hotel is held to the cap without invoice too.
            ->where('lines.3.cap', '800.00')
            ->where('lines.3.upToCap', '800.00'));

    $policy->update(['accept_up_to_cap' => false]);
    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page->where('lines.1.cap', '800.00')->where('lines.1.upToCap', null)->where('lines.1.noInvoiceRequest', null));

    // With a cap per request without invoice (C-17): each receipt without invoice says it and what the request adds up
    // without invoice still claimed; an invoice says nothing of it.
    $policy->update(['no_invoice_request_cap_cents' => 4_000_00]);
    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines.0.noInvoiceRequest', null)
            ->where('lines.1.noInvoiceRequest', ['cap' => '4000.00', 'total' => '5209.92'])
            ->where('lines.3.noInvoiceRequest', ['cap' => '4000.00', 'total' => '5209.92']));

    // What the company wallet paid has no invoice of each load and is never held to the caps without one (C-27).
    ExpenseLine::query()->whereKey($dinner->id)->update(['paid_with' => 'company_wallet']);
    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines.1.noInvoiceRequest', null)
            ->where('lines.1.paidWith', 'company_wallet')
            ->where('lines.3.noInvoiceRequest', ['cap' => '4000.00', 'total' => Mxn::plain(5_209_92 - $dinner->amount_cents)]));
});

/** A line of the request with what the reader read of a fixture of tests/Fixtures/expenses, spent on a day. */
function taxedLine(ExpenseRequest $request, ExpenseCategory $category, string $fixture, string $uuid, string $day, int $cents, array $replace = []): ExpenseLine
{
    $facts = CfdiReader::read(strtr((string) file_get_contents(__DIR__."/../../Fixtures/expenses/{$fixture}.xml"), $replace));

    return ExpenseLine::factory()->invoiced($uuid)->create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'category_id' => $category->id, 'amount_cents' => $cents,
        'cfdi_total_cents' => $facts->totalCents, 'spent_on' => $day, 'cfdi' => $facts->breakdown?->toArray(), 'created_at' => "{$day} 18:00:00"]);
}

it('gives accounting the taxes of each invoice, how it was paid, its use and its notices, and nothing of the kind without one', function (): void {
    $request = panelRequest($this->ana, RequestStatus::InReview, ['amount_cents' => 12_000_00, 'released_cents' => 12_000_00, 'released_at' => '2026-11-03 18:00:00']);
    taxedLine($request, $this->hotel, 'cfdi40-hotel', '1b3c5d7e-2f4a-4b6c-8d9e-0a1b2c3d4e01', '2026-11-10', 4_557_20);
    taxedLine($request, $this->hotel, 'cfdi40-fees', '5f7a9b1c-6d8e-4f0a-8b3c-4d5e6f7a8b05', '2026-11-11', 2_860_00);
    taxedLine($request, $this->hotel, 'cfdi40-flight', '2c4d6e8f-3a5b-4c7d-9e0f-1a2b3c4d5e02', '2026-11-12', 3_213_20);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->hotel->id, 'amount_cents' => 100_00, 'photo_path' => 'receipts/taxi.jpg', 'created_at' => '2026-11-13 18:00:00']);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines.0.taxes', [
                'rows' => [
                    ['label' => 'Subtotal', 'amount' => '3820.00', 'base' => null],
                    ['label' => 'IVA 16 %', 'amount' => '611.20', 'base' => '3820.00'],
                    ['label' => 'ISH', 'amount' => '126.00', 'base' => null],
                ],
                'payment' => [
                    ['label' => 'Forma de pago', 'value' => '04 · Tarjeta de crédito'],
                    ['label' => 'Método de pago', 'value' => 'PUE · Pago en una sola exhibición'],
                    ['label' => 'Uso del CFDI', 'value' => 'G03 · Gastos en general'],
                ],
                'notices' => ['Consumo en restaurante: fuera de viáticos solo se deduce el 8.5 %, y pagado con tarjeta.'],
            ])
            ->where('lines.1.taxes.rows', [
                ['label' => 'Subtotal', 'amount' => '3000.00', 'base' => null],
                ['label' => 'IVA 16 %', 'amount' => '480.00', 'base' => '3000.00'],
                ['label' => 'ISR retenido', 'amount' => '-300.00', 'base' => null],
                ['label' => 'IVA retenido', 'amount' => '-320.00', 'base' => null],
            ])
            ->where('lines.1.taxes.notices', ['Trae retenciones: la empresa debe enterarlas, y se paga el total, no el subtotal más el IVA.'])
            ->where('lines.2.taxes.rows', [
                ['label' => 'Subtotal', 'amount' => '2770.00', 'base' => null],
                ['label' => 'IVA 16 %', 'amount' => '443.20', 'base' => '2770.00'],
                ['label' => 'TUA (ya en los conceptos)', 'amount' => '520.00', 'base' => null],
                ['label' => 'Otros cargos YQ (ya en los conceptos)', 'amount' => '150.00', 'base' => null],
            ])
            ->where('lines.3.taxes', null));

    ExpenseSetting::query()->create(['tenant_id' => $this->tenant->id, 'isr_cap_warnings' => false]);
    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page->where('lines.0.taxes.notices', []));
});

it('tells accounting of the food of a day above the cap of the LISR on every invoice of that day, and of the discount, the border and the local withheld', function (): void {
    $request = panelRequest($this->ana, RequestStatus::InReview, ['amount_cents' => 12_000_00, 'released_cents' => 12_000_00, 'released_at' => '2026-11-03 18:00:00']);
    taxedLine($request, $this->hotel, 'cfdi40-restaurant-tip', '3d5e7f9a-4b6c-4d8e-8f1a-2b3c4d5e6f03', '2026-11-11', 1_600_00);
    taxedLine($request, $this->hotel, 'cfdi40-border', '6a8b0c2d-7e9f-4a1b-9c4d-5e6f7a8b9c06', '2026-11-11', 1_022_00, ['<cfdi:Complemento>' => '<cfdi:Complemento><implocal:ImpuestosLocales xmlns:implocal="http://www.sat.gob.mx/implocal" version="1.0" TotaldeRetenciones="0.00" TotaldeTraslados="0.00"><implocal:RetencionesLocales ImpLocRetenido="Cedular" TasadeRetencion="1.00" Importe="0.00"/></implocal:ImpuestosLocales>']);

    $food = 'Alimentos de ese día por $2,150.00: la ley del ISR deduce hasta $750.00 diarios por persona.';
    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines.0.taxes.notices', ['Consumo en restaurante: fuera de viáticos solo se deduce el 8.5 %, y pagado con tarjeta.', 'Propina incluida en la factura: no causa IVA.', $food])
            ->where('lines.1.taxes.rows', [
                ['label' => 'Subtotal', 'amount' => '1050.00', 'base' => null],
                ['label' => 'Descuento', 'amount' => '-100.00', 'base' => null],
                ['label' => 'IVA 8 %', 'amount' => '72.00', 'base' => '900.00'],
                ['label' => 'IVA 0 %', 'amount' => '0.00', 'base' => '50.00'],
                ['label' => 'Cedular (retenido)', 'amount' => '0.00', 'base' => null],
            ])
            ->where('lines.1.taxes.notices.2', $food));
});

it('tells accounting when what the company card paid has an invoice of another form of payment', function (): void {
    $request = panelRequest($this->ana, RequestStatus::InReview, ['released_cents' => 12_000_00, 'released_at' => '2026-11-03 18:00:00']);
    taxedLine($request, $this->hotel, 'cfdi40-fees', '5f7a9b1c-6d8e-4f0a-8b3c-4d5e6f7a8b05', '2026-11-11', 2_860_00)->forceFill(['paid_with' => 'company_card'])->save();

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines.0.paidWith', 'company_card')
            ->where('lines.0.taxes.notices', fn ($notices): bool => collect($notices)->last() === 'Pagado con la tarjeta de la empresa, pero la factura dice forma de pago 03 · Transferencia electrónica: se esperaba 04 (tarjeta de crédito) o 28 (tarjeta de débito).'));
});

it('gives no balance to a request without what was spent, and of a reimbursement sets what was accepted against what was asked', function (): void {
    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, panelRequest($this->ana, RequestStatus::AwaitingAccounting)]))
        ->assertInertia(fn (Assert $page) => $page->where('balance', null)->where('request.releasedOn', null));

    [$request, $line] = inPanelReview();
    $line->forceFill(['status' => LineStatus::Rejected, 'rejection_reason' => 'La foto no se lee.'])->save();

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page->where('balance', ['base' => '3000.00', 'accepted' => '0.00', 'pending' => '0.00', 'rest' => '3000.00', 'short' => false, 'company' => null, 'reviewed' => 1, 'count' => 1]));
});

// What the company paid with its card or its wallet is never set against the advance (C-27): the balance tells it apart.
it('sets against what was given of an advance only what the person paid, and tells apart what the company paid', function (): void {
    $advance = panelRequest($this->ana, RequestStatus::InReview, ['released_cents' => 5_000_00]);
    $spent = fn (int $cents, LineStatus $status, string $paidWith) => ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id, 'amount_cents' => $cents, 'status' => $status, 'paid_with' => $paidWith, 'photo_path' => 'receipts/p.jpg', ...($status === LineStatus::Rejected ? ['rejection_reason' => 'No se lee.'] : [])]);
    $spent(2_000_00, LineStatus::Accepted, 'own');
    $spent(1_000_00, LineStatus::Pending, 'own');
    $spent(3_000_00, LineStatus::Accepted, 'company_card');
    $spent(400_00, LineStatus::Pending, 'company_wallet');
    $spent(100_00, LineStatus::Rejected, 'company_wallet');

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('balance', ['base' => '5000.00', 'accepted' => '2000.00', 'pending' => '1000.00', 'rest' => '2000.00', 'short' => false, 'company' => '3400.00', 'reviewed' => 3, 'count' => 5])
            ->where('request.proven', '2000.00'));
});

it('lets only accounting or the owner review the receipts and mark paid', function (): void {
    expect(RoutePermissions::for('tenant.expenses.lines.accept'))->toBe('approve-expenses-accounting')
        ->and(RoutePermissions::for('tenant.expenses.lines.accept-up-to-cap'))->toBe('approve-expenses-accounting')
        ->and(RoutePermissions::for('tenant.expenses.lines.reject'))->toBe('approve-expenses-accounting')
        ->and(RoutePermissions::for('tenant.expenses.requests.paid'))->toBe('approve-expenses-accounting');
});

it('shows each receipt with what accounting said of it, and lets accounting review them while it is in review', function (): void {
    [$request, $line] = inPanelReview();
    $line->forceFill(['status' => LineStatus::Rejected, 'rejection_reason' => 'La foto no se lee.'])->save();

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines.0.phase', 'actual')
            ->where('lines.0.status', 'rejected')
            ->where('lines.0.rejectionReason', 'La foto no se lee.')
            ->where('canReview', true)
            ->where('canPay', false)
            ->where('canDecide', false));

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page->where('canReview', false));
});

it('accepts and rejects a receipt from the panel and says so', function (): void {
    [$request, $line] = inPanelReview();

    $this->actingAs($this->carla)->post(route('tenant.expenses.lines.reject', [$this->tenant, $request, $line]), ['reason' => 'La foto no se lee.'])
        ->assertRedirect(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Comprobante rechazado.']);
    expect($line->refresh()->rejection_reason)->toBe('La foto no se lee.');

    $line->forceFill(['status' => LineStatus::Pending, 'rejection_reason' => null])->save();
    $this->post(route('tenant.expenses.lines.accept', [$this->tenant, $request, $line]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Comprobante aceptado.']);
    expect($request->refresh()->status)->toBe(RequestStatus::Approved);

    $this->post(route('tenant.expenses.lines.accept', [$this->tenant, $request, $line]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Ya se resolvió.']);
});

it('rejects a receipt only with a reason', function (): void {
    [$request, $line] = inPanelReview();

    $this->actingAs($this->carla)->post(route('tenant.expenses.lines.reject', [$this->tenant, $request, $line]), ['reason' => 'Nop.'])->assertSessionHasErrors('reason');

    expect($line->refresh()->status)->toBe(LineStatus::Pending);
});

it('answers 404 to a receipt of another request, or of another company', function (): void {
    [$request] = inPanelReview();
    [, $other] = inPanelReview();
    $foreign = ExpenseLine::factory()->actual()->create();

    $this->actingAs($this->carla)->post(route('tenant.expenses.lines.accept', [$this->tenant, $request, $other]))->assertNotFound();
    $this->post(route('tenant.expenses.lines.accept', [$this->tenant, $request, $foreign->id]))->assertNotFound();

    expect($other->refresh()->status)->toBe(LineStatus::Pending);
});

it('refuses an accountant the receipts of their own request before reading what they sent', function (): void {
    $this->carla->forceFill(['email' => 'ana@acme.test'])->save();
    [$request, $line] = inPanelReview();

    $this->actingAs($this->carla)->post(route('tenant.expenses.lines.reject', [$this->tenant, $request, $line]), ['reason' => ''])->assertForbidden();
    $this->post(route('tenant.expenses.lines.accept', [$this->tenant, $request, $line]))->assertForbidden();

    expect($line->refresh()->status)->toBe(LineStatus::Pending);
});

it('keeps whoever only views or manages Gastos from reviewing or paying', function (TenantRole $role): void {
    [$request, $line] = inPanelReview();

    $this->actingAs(memberOf($this->tenant, $role))->post(route('tenant.expenses.lines.accept', [$this->tenant, $request, $line]))->assertForbidden();
    $this->post(route('tenant.expenses.requests.paid', [$this->tenant, $request]))->assertForbidden();
})->with([TenantRole::Viewer, TenantRole::Hr]);

it('marks an approved reimbursement paid from the panel and says so', function (): void {
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page->where('canPay', true)->where('canReview', false));
    $this->post(route('tenant.expenses.requests.paid', [$this->tenant, $request]))
        ->assertRedirect(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Reembolso marcado como pagado.']);

    expect($request->refresh()->status)->toBe(RequestStatus::Settled)
        ->and(AuditEntry::query()->sole()->event)->toBe('expenses.marked_paid');
});

it('shows a settled advance with what was proven, what is returned, and the reimbursement of what was missing', function (): void {
    $advance = panelRequest($this->ana, RequestStatus::Settled, ['amount_cents' => 5_000_00, 'released_cents' => 5_000_00, 'returned_cents' => 800_00]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id, 'amount_cents' => 4_200_00, 'status' => LineStatus::Accepted]);
    $short = panelRequest($this->caro, RequestStatus::Settled, ['released_cents' => 5_000_00, 'settled_at' => '2026-11-04 05:30:00']);
    $child = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::AwaitingManager)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->caro->id, 'parent_request_id' => $short->id, 'amount_cents' => 600_00, 'approver_employee_id' => $this->boss->id, 'current_level' => 1, 'required_levels' => 2, 'step_started_on' => '2026-11-03', 'created_at' => '2026-11-04 05:30:00']);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page->where('request.proven', '4200.00')->where('request.returned', '800.00')->where('request.shortfall', null)->where('request.parentId', null));
    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $short]))
        ->assertInertia(fn (Assert $page) => $page->where('request.returned', null)->where('request.settledOn', '2026-11-03')->where('request.shortfall', [
            'id' => $child->id, 'amount' => '600.00', 'status' => 'awaiting_manager', 'statusLabel' => 'Con su jefe', 'approver' => 'Beto Ruiz',
            'level' => 1, 'levels' => 2, 'createdOn' => '2026-11-03', 'stepStartedOn' => '2026-11-03', 'settledOn' => null, 'escalationDays' => 3,
        ]));

    // The business days of the rule in force before the next manager steps in: they say so while a manager has it.
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'escalation_business_days' => 1]);
    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $short]))
        ->assertInertia(fn (Assert $page) => $page->where('request.shortfall.escalationDays', 1));

    $child->forceFill(['status' => RequestStatus::Settled, 'approver_employee_id' => null, 'settled_at' => '2026-11-05 17:00:00'])->save();
    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $short]))
        ->assertInertia(fn (Assert $page) => $page->where('request.shortfall.statusLabel', 'Liquidada')->where('request.shortfall.approver', null)->where('request.shortfall.escalationDays', null)->where('request.shortfall.settledOn', '2026-11-05'));
    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $child]))
        ->assertInertia(fn (Assert $page) => $page->where('request.parentId', $short->id)->where('request.proven', null));
});

it('says whether an advance is overdue to whoever looks, not only to who resolves it', function (): void {
    $advance = panelRequest($this->ana, RequestStatus::Released, ['released_cents' => 4_200_00, 'released_at' => '2026-10-20 18:00:00', 'proof_due_on' => '2026-11-03', 'overdue_at' => '2026-11-04 06:50:00']);

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page->where('request.overdue', true)->where('request.statusLabel', 'Vencido')->where('canResolveOverdue', false));

    $advance->forceFill(['status' => RequestStatus::Settled, 'overdue_resolution' => 'payroll', 'settled_at' => '2026-11-05 17:00:00'])->save();
    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page->where('request.overdue', false)->where('request.settledOn', '2026-11-05')->where('request.overdueResolution', 'Descuento por nómina'));
});

it('offers paying only a reimbursement, and confirming the return only of an advance', function (): void {
    $advance = panelRequest($this->ana, RequestStatus::Approved, ['released_cents' => 4_200_00, 'released_at' => now(), 'proof_due_on' => '2026-11-25']);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page->where('canPay', false));
    $this->post(route('tenant.expenses.requests.paid', [$this->tenant, $advance]))->assertSessionHasErrors('request');

    expect($advance->refresh()->status)->toBe(RequestStatus::Approved);
});

// An advance whose proof left money over waits for its return: accounting confirms it from the panel.

/** Ana's advance of $5,000 proven with $4,200, waiting for the $800 left over. */
function owingAdvance(): ExpenseRequest
{
    $advance = panelRequest(test()->ana, RequestStatus::Released, ['amount_cents' => 5_000_00]);
    $advance->forceFill(['released_cents' => 5_000_00, 'status' => RequestStatus::Approved])->save();
    ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'category_id' => test()->hotel->id, 'amount_cents' => 4_200_00, 'status' => LineStatus::Accepted]);

    return $advance;
}

it('lets only accounting or the owner confirm a return', function (): void {
    expect(RoutePermissions::for('tenant.expenses.requests.returned'))->toBe('approve-expenses-accounting');
});

it('shows an advance waiting for what is left over, and lets accounting confirm its return', function (): void {
    $advance = owingAdvance();

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('request.statusLabel', 'Por devolver')->where('request.owed', '800.00')->where('request.returned', null)
            ->where('canConfirmReturn', true)->where('canPay', false));
    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => 'pay']))
        ->assertInertia(fn (Assert $page) => $page->where('counts.pay', 1)->where('requests.data.0.statusLabel', 'Por devolver'));

    $this->post(route('tenant.expenses.requests.returned', [$this->tenant, $advance]))
        ->assertRedirect(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Devolución confirmada.']);

    expect($advance->refresh()->only(['status', 'returned_cents']))->toBe(['status' => RequestStatus::Settled, 'returned_cents' => 800_00]);
    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page->where('request.owed', null)->where('request.returned', '800.00')->where('canConfirmReturn', false));
});

it('keeps whoever only views from confirming a return, and an accountant from their own, before reading what they sent', function (): void {
    $advance = owingAdvance();
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->post(route('tenant.expenses.requests.returned', [$this->tenant, $advance]))->assertForbidden();

    $this->carla->forceFill(['email' => 'ana@acme.test'])->save();
    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))->assertInertia(fn (Assert $page) => $page->where('canConfirmReturn', false));
    $this->post(route('tenant.expenses.requests.returned', [$this->tenant, $advance]))->assertForbidden();

    expect($advance->refresh()->status)->toBe(RequestStatus::Approved);
});

it('opens an advance given or settled in a fixed number of queries', function (RequestStatus $status, int $queries): void {
    $advance = panelRequest($this->ana, $status);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id, 'status' => LineStatus::Accepted]);
    $this->actingAs($this->carla);
    $this->expectsDatabaseQueryCount($queries);

    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))->assertOk();
})->with([
    // The same as any request, without a project to name, and what was proven.
    'released' => [RequestStatus::Released, EXPENSES_REQUEST_QUERIES],
    // And the reimbursement of what was missing, and whether that or a cancellation closed its receipts to be undone.
    'settled' => [RequestStatus::Settled, EXPENSES_REQUEST_QUERIES + 3],
]);

it('says «Vencido» of an advance overdue and unresolved, as its tab counts it, and «Entregado» while in time', function (): void {
    $overdue = panelRequest($this->ana, RequestStatus::Released, ['overdue_at' => '2026-11-04 18:00:00']);
    $inTime = panelRequest($this->ana, RequestStatus::Released);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $overdue]))
        ->assertInertia(fn (Assert $page) => $page->where('request.status', 'released')->where('request.statusLabel', 'Vencido'));
    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $inTime]))
        ->assertInertia(fn (Assert $page) => $page->where('request.statusLabel', 'Entregado'));
    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => 'overdue']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.data.0.statusLabel', 'Vencido'));
});
