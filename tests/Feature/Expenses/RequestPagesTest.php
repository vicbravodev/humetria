<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\RequestPages;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\RoutePermissions;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

mutates(RequestPages::class);

// The session and the company (platform roles, company, membership, roles and permissions), the page and its count, once
// for the whole page the people of its rows and their areas, the counts by status and of the overdue, and the company switcher.
const EXPENSES_REQUESTS_QUERIES = 15;

// The same, then the request, its project, its approvals, its people and their areas, the members of the company (whether
// whoever looks asked for it, and who decided), the people with their email, its lines and their categories.
const EXPENSES_REQUEST_QUERIES = 20;

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    // Thursday 5 November 2026, noon in Mexico City.
    $this->travelTo('2026-11-05 18:00:00');
    Queue::fake();
    $this->boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beto Ruiz']);
    $this->ana = Employee::factory()->reportingTo($this->boss)->create(['name' => 'Ana Solís', 'email' => 'ana@acme.test']);
    $this->caro = Employee::factory()->reportingTo($this->boss)->create(['name' => 'Caro Luz']);
    $this->carla = memberOf($this->tenant, TenantRole::Accounting);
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
            ->where('counts', ['release' => 2, 'review' => 1, 'pay' => 1, 'overdue' => 1, 'all' => 6])
            ->where('requests.total', 2)
            ->where('requests.per_page', RequestPages::PER_PAGE)
            ->where('requests.data.0', ['id' => $older->id, 'name' => 'Ana Solís', 'kindLabel' => 'Anticipo', 'amount' => '4200.50', 'status' => 'awaiting_accounting', 'statusLabel' => 'Con contabilidad', 'startsOn' => '2026-11-09', 'endsOn' => '2026-11-11', 'askedOn' => '2026-11-02', 'proofDueOn' => null])
            ->where('requests.data.1.id', $newer->id));
});

it('shows each tab what it holds, and an unknown tab as the first', function (string $tab, int $total): void {
    panelRequest($this->ana, RequestStatus::AwaitingAccounting);
    ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    panelRequest($this->ana, RequestStatus::Released, ['overdue_at' => '2026-11-04 18:00:00']);
    panelRequest($this->ana, RequestStatus::Released, ['overdue_at' => '2026-11-04 18:00:00', 'overdue_resolution' => 'returned']);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => $tab]))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', $total));
})->with([
    'review' => ['review', 1],
    'overdue, unresolved only' => ['overdue', 1],
    'all' => ['all', 4],
    'unknown' => ['nope', 1],
]);

it('finds by the name of who asked, and the counts follow the search', function (): void {
    panelRequest($this->ana, RequestStatus::AwaitingAccounting);
    panelRequest($this->caro, RequestStatus::AwaitingAccounting);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.index', [$this->tenant, 'q' => 'caro']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('q', 'caro')
            ->where('counts.release', 1)
            ->where('requests.data.0.name', 'Caro Luz'));
});

it('opens a request with who had it, what each one decided, its lines and what the SAT said', function (): void {
    $project = ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Cliente Norte']);
    $request = panelRequest($this->ana, RequestStatus::AwaitingAccounting, ['project_id' => $project->id, 'created_at' => '2026-11-02 18:00:00']);
    $approval = ExpenseApproval::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'approver_employee_id' => $this->boss->id, 'decided_at' => '2026-11-03 18:00:00']);
    $line = ExpenseLine::factory()->invoiced('6f0c6a40-1b7e-4b47-9a52-3d1e2f9a8c11')->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->hotel->id, 'amount_cents' => 4_200_00, 'exceeds_policy' => true, 'sat_status' => SatStatus::NotFound]);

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
            ])
            ->where('approvals', [['id' => $approval->id, 'step' => 'Nivel 1', 'who' => 'Beto Ruiz', 'decision' => 'approved', 'decisionLabel' => 'Aprobó', 'decidedOn' => '2026-11-03', 'reason' => null]])
            ->where('lines.0.id', $line->id)
            ->where('lines.0.exceedsPolicy', true)
            ->where('lines.0.sat', 'not_found')
            ->where('canDecide', true)
            ->where('ownRequest', false));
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

it('keeps the owner deciding in place of accounting in the audit trail', function (): void {
    $request = panelRequest($this->ana, RequestStatus::AwaitingAccounting);

    $this->actingAs(ownerOf($this->tenant))->post(route('tenant.expenses.requests.reject', [$this->tenant, $request]), ['reason' => 'Sin presupuesto este mes.'])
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
