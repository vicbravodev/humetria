<?php

declare(strict_types=1);

use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\ExpensesWorkerSection;
use App\Modules\Expenses\Support\PortalTeamPages;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

mutates(PortalTeamPages::class);

// The company of the address and twice its row, the session (the person's state, the person and their area), whether the
// person's own center has Gastos (the person, their area and the center) and, without it, whether something they asked for is
// still open (final ruling #1), then the count and the page of the requests and, once for the whole page, their people and
// areas, their projects, their lines and their categories.
const EXPENSES_PORTAL_TEAM_QUERIES = 17;

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['trade_name' => 'Acme']));
    // Tuesday 3 November 2026, noon in Mexico City.
    $this->travelTo('2026-11-03 18:00:00');
    Queue::fake();
    $this->office = WorkCenter::factory()->for($this->tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]);
    // Beto leads Ana and Caro; Dora, beside him, leads Dan. Beto's own center has no Gastos: he still answers his team.
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beto Ruiz', 'work_center_id' => $this->plant->id]);
    $this->ana = Employee::factory()->reportingTo($this->boss)->create(['name' => 'Ana Solís', 'work_center_id' => $this->office->id]);
    $this->caro = Employee::factory()->reportingTo($this->boss)->create(['name' => 'Caro Luz', 'work_center_id' => $this->office->id]);
    $this->dora = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Dora Paz']);
    $this->dan = Employee::factory()->reportingTo($this->dora)->create(['name' => 'Dan Gil']);
    $this->hotel = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hospedaje']);
    $this->slug = asPerson($this->boss->id);
});

/**
 * A request waiting for whoever leads the person, at the first of one level.
 *
 * @param  array<string, mixed>  $attributes
 */
function expenseTeamRequest(Employee $person, array $attributes = []): ExpenseRequest
{
    return ExpenseRequest::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'approver_employee_id' => $person->manager_id, ...$attributes]);
}

it('lives in the pages of the manager, throttled as the rest of the portal, and answering takes a recent proof', function (): void {
    expect(route('portal.expenses.team.show', 'acme', absolute: false))->toBe('/me/acme/expenses/team')
        ->and(route('portal.expenses.team.approve', ['acme', 'r1'], absolute: false))->toBe('/me/acme/expenses/team/r1/approve')
        ->and(route('portal.expenses.team.reject', ['acme', 'r1'], absolute: false))->toBe('/me/acme/expenses/team/r1/reject')
        ->and(Route::getRoutes()->getByName('portal.expenses.team.show')?->gatherMiddleware())->toContain('throttle:portal-views')
        ->and(Route::getRoutes()->getByName('portal.expenses.team.approve')?->gatherMiddleware())->toContain('throttle:portal-actions')->toContain('worker.proof')
        ->and(Route::getRoutes()->getByName('portal.expenses.team.reject')?->gatherMiddleware())->toContain('throttle:portal-actions')->toContain('worker.proof');
});

it('shows a manager only what waits for them, the oldest first, with its reason, its lines, what the SAT said and the invoice above a line', function (): void {
    $project = ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Cliente Norte']);
    $later = expenseTeamRequest($this->caro, ['kind' => RequestKind::Reimbursement, 'amount_cents' => 850_00, 'starts_on' => '2026-10-28', 'ends_on' => '2026-10-28', 'reason' => 'Taxi al aeropuerto', 'required_levels' => 2]);
    $first = expenseTeamRequest($this->ana, ['created_at' => '2026-11-02 18:00:00', 'project_id' => $project->id]);
    $line = ExpenseLine::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $first->id, 'category_id' => $this->hotel->id, 'amount_cents' => 4_200_00, 'exceeds_policy' => true, 'overrun_reason' => 'Es temporada alta.']);
    $invoiced = ExpenseLine::factory()->invoiced('6f0c6a40-1b7e-4b47-9a52-3d1e2f9a8c11')->create(['tenant_id' => $this->tenant->id, 'request_id' => $later->id, 'category_id' => $this->hotel->id, 'amount_cents' => 850_00, 'sat_status' => SatStatus::Cancelled]);
    // Not theirs to answer: a peer's, one already answered, one with accounting.
    expenseTeamRequest($this->dan);
    expenseTeamRequest($this->ana, ['status' => RequestStatus::Rejected, 'approver_employee_id' => null]);
    ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    $this->expectsDatabaseQueryCount(EXPENSES_PORTAL_TEAM_QUERIES);

    $this->get(route('portal.expenses.team.show', $this->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/portal-team')
            ->where('slug', $this->tenant->slug)
            ->where('company', 'Acme')
            ->where('ownExpenses', false)
            ->where('requests.total', 2)
            ->where('requests.per_page', PortalTeamPages::PER_PAGE)
            ->where('requests.data', [
                ['id' => $first->id, 'name' => 'Ana Solís', 'kindLabel' => 'Anticipo', 'amount' => '4200.00', 'startsOn' => '2026-11-09', 'endsOn' => '2026-11-11', 'reason' => 'Visita a la planta de Monterrey', 'project' => 'Cliente Norte', 'level' => 1, 'levels' => 1, 'lines' => [
                    ['id' => $line->id, 'phase' => 'estimate', 'status' => 'pending', 'rejectionReason' => null, 'category' => 'Hospedaje', 'amount' => '4200.00', 'accepted' => null, 'exceedsPolicy' => true, 'spentOn' => null, 'description' => null, 'overrunReason' => 'Es temporada alta.', 'receipts' => [], 'deductible' => false, 'paidWith' => 'own', 'sat' => null, 'invoiceTotal' => null],
                ]],
                ['id' => $later->id, 'name' => 'Caro Luz', 'kindLabel' => 'Reembolso', 'amount' => '850.00', 'startsOn' => '2026-10-28', 'endsOn' => '2026-10-28', 'reason' => 'Taxi al aeropuerto', 'project' => null, 'level' => 1, 'levels' => 2, 'lines' => [
                    ['id' => $invoiced->id, 'phase' => 'actual', 'status' => 'pending', 'rejectionReason' => null, 'category' => 'Hospedaje', 'amount' => '850.00', 'accepted' => null, 'exceedsPolicy' => false, 'spentOn' => $invoiced->spent_on?->toDateString(), 'description' => $invoiced->description, 'overrunReason' => null, 'receipts' => ['xml'], 'deductible' => $invoiced->deductible, 'paidWith' => 'own', 'sat' => 'cancelled', 'invoiceTotal' => '10403.20'],
                ]],
            ]));
});

it('takes a manager whose center has Gastos on back to their own expenses', function (): void {
    $this->boss->forceFill(['work_center_id' => $this->office->id])->save();

    $this->get(route('portal.expenses.team.show', $this->slug))->assertInertia(fn (Assert $page) => $page->where('ownExpenses', true)->where('requests.total', 0));
});

it('approves from the portal and says so', function (): void {
    $request = expenseTeamRequest($this->ana);

    $this->post(route('portal.expenses.team.approve', [$this->slug, $request->id]))
        ->assertRedirect(route('portal.expenses.team.show', $this->slug))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Solicitud aprobada.']);

    expect($request->refresh()->status)->toBe(RequestStatus::AwaitingAccounting);
});

it('rejects only with a reason, which the person reads', function (): void {
    $request = expenseTeamRequest($this->ana);

    $this->post(route('portal.expenses.team.reject', [$this->slug, $request->id]), ['reason' => 'Nop'])->assertSessionHasErrors('reason');
    expect($request->refresh()->status)->toBe(RequestStatus::AwaitingManager);

    $this->post(route('portal.expenses.team.reject', [$this->slug, $request->id]), ['reason' => 'Sin presupuesto este mes.'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Solicitud rechazada.']);
    expect($request->refresh()->status)->toBe(RequestStatus::Rejected);
});

it('tells a manager whose answer came late that it was already resolved, and changes nothing', function (): void {
    $request = expenseTeamRequest($this->ana);
    $this->post(route('portal.expenses.team.approve', [$this->slug, $request->id]));

    $this->post(route('portal.expenses.team.reject', [$this->slug, $request->id]), ['reason' => 'Lo pensé mejor'])
        ->assertRedirect(route('portal.expenses.team.show', $this->slug))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Ya se resolvió.']);

    expect($request->refresh()->status)->toBe(RequestStatus::AwaitingAccounting);
});

it('answers 404 to a request that never was theirs, of the company or of another one', function (Closure $request): void {
    $this->post(route('portal.expenses.team.approve', [$this->slug, $request()->id]))->assertNotFound();
})->with([
    'a peer' => [fn () => expenseTeamRequest(test()->dan)],
    'another company' => [fn () => ExpenseRequest::factory()->create()],
]);

it('offers the team in the start of a manager, with how many wait, even when their own center has no Gastos', function (): void {
    $section = resolve(ExpensesWorkerSection::class);
    $beto = new WorkerIdentity($this->tenant->id, $this->boss->id, 'Acme', 'Beto Ruiz');

    expect($section->for($beto))->toBeNull();

    expenseTeamRequest($this->ana);
    expenseTeamRequest($this->caro);
    $link = $section->for($beto);

    expect($link?->label)->toBe('Gastos de mi equipo')
        ->and($link?->href)->toBe(route('portal.expenses.team.show', $this->tenant->slug))
        ->and($link?->pending)->toBe(2);

    $this->boss->forceFill(['work_center_id' => $this->office->id])->save();
    $link = $section->for($beto);

    expect($link?->label)->toBe('Mis gastos')
        ->and($link?->href)->toBe(route('portal.expenses.show', $this->tenant->slug))
        ->and($link?->pending)->toBe(2);
});

it('tells «Mis gastos» how many of the team wait for the person', function (): void {
    $this->boss->forceFill(['work_center_id' => $this->office->id])->save();
    expenseTeamRequest($this->ana);

    $this->get(route('portal.expenses.show', $this->slug))->assertInertia(fn (Assert $page) => $page->where('teamPending', 1));
});

it('offers nothing of Gastos in the start once the company no longer has it, though something still waits', function (): void {
    expenseTeamRequest($this->ana);
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config()->string('app.display_timezone')));

    expect(resolve(ExpensesWorkerSection::class)->for(new WorkerIdentity($this->tenant->id, $this->boss->id, 'Acme', 'Beto Ruiz')))->toBeNull();
});
