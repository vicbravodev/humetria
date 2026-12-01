<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Seating\Http\Controllers\SeatingController;
use App\Modules\Seating\Models\PositionAssignment;
use App\Modules\Seating\Models\SeatingProfile;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Seating\Support\RoutePages;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Inertia\Testing\AssertableInertia as Assert;

mutates(SeatingController::class, RoutePages::class);

// Rediseño v2, board V3-Inspeccion (A17) for Ley Silla: by center, what an inspector would ask for of the thirteen
// requirements, what the center can show and what is missing (in the order of the route), each with its button.

beforeEach(function (): void {
    $this->travelTo('2026-11-02 12:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Querétaro']);
    $where = ['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id];
    SeatingProfile::factory()->create($where);
    $position = StandingPosition::factory()->create($where);
    PositionAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'position_id' => $position->id, 'employee_id' => Employee::factory()->create($where)->id]);
});

function seatingInspection(?WorkCenter $center = null): Illuminate\Testing\TestResponse
{
    return test()->get(route('tenant.seating.inspection', [test()->tenant, ($center ?? test()->center)->id]));
}

it('splits the requirements into what is missing, in the order of the route, and what you can show', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    seatingInspection()->assertInertia(fn (Assert $page) => $page->component('seating/inspection')
        ->where('workCenter', ['id' => $this->center->id, 'name' => 'Planta Querétaro'])
        ->where('applicable', 11)
        ->where('ready', fn ($ready): bool => collect($ready)->pluck('numeral')->all() === ['R1'])
        ->where('ready.0', fn ($row): bool => $row['title'] === 'Los puestos de pie, con su Figura 1' && $row['action'] === 'Ver puestos' && $row['href'] === route('tenant.seating.center', [$this->tenant, $this->center->id]))
        ->where('missing', fn ($missing): bool => collect($missing)->pluck('numeral')->all() === ['R4', 'R6', 'R2', 'R3', 'R8', 'R9', 'R7', 'R10', 'R12', 'R13'])
        ->where('missing.0', fn ($row): bool => $row['detail'] === '1 puesto sin asiento' && $row['action'] === 'Registrar asientos')
        ->where('dossierHref', route('tenant.seating.dossier', [$this->tenant, $this->center->id])));
});

// C-03: what does not apply is not counted, but the page says which requirements and why.
it('says which requirements do not apply and why', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));
    seatingInspection()->assertInertia(fn (Assert $page) => $page->where('notApplicable', ['R5 y R11 no aplican: ningún puesto con resultado B o C.']));

    $empty = WorkCenter::factory()->for($this->tenant)->create();
    SeatingProfile::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $empty->id, 'no_standing_positions' => true]);
    seatingInspection($empty)->assertOk()->assertInertia(fn (Assert $page) => $page->where('notApplicable', ['R2, R3, R4, R5, R6, R7, R8, R9, R10, R11, R12 y R13 no aplican: el centro declaró que nadie trabaja de pie.'])->where('applicable', 1)->where('missing', []));
});

it('keeps what has nothing registered out of «Lo puedes mostrar», with what is missing to register', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    seatingInspection()->assertInertia(fn (Assert $page) => $page
        ->where('ready', fn ($ready): bool => collect($ready)->doesntContain(fn (array $row): bool => $row['state'] === 'pending'))
        ->where('missing', fn ($missing): bool => collect($missing)->where('state', 'pending')->pluck('detail', 'numeral')->all() === [
            'R6' => 'Aún no hay asientos registrados',
            'R3' => 'Aún no hay evaluaciones firmadas',
            'R8' => 'Aún no hay evaluaciones firmadas',
            'R9' => 'Aún no hay evaluaciones firmadas',
            'R7' => 'Aún no hay evaluaciones firmadas',
        ]));
});

it('says what R2 waits for while the positions have nobody assigned, and R2 and R4 while there are no positions', function (): void {
    PositionAssignment::query()->delete();
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    seatingInspection()->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('missing', fn ($missing): bool => collect($missing)->firstWhere('numeral', 'R2')['detail'] === 'Aún no hay personas asignadas a los puestos'));

    $empty = WorkCenter::factory()->for($this->tenant)->create();
    seatingInspection($empty)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('missing', fn ($missing): bool => collect($missing)->whereIn('numeral', ['R2', 'R4'])->pluck('detail', 'numeral')->all() === ['R4' => 'Aún no hay puestos registrados', 'R2' => 'Aún no hay personas asignadas a los puestos']));
});

it('shows a viewer what is missing without the ways to fix it nor the dossier', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

    seatingInspection()->assertInertia(fn (Assert $page) => $page
        ->where('missing.0.href', null)
        ->where('dossierHref', null));
});

it('is open to the Comisión of the center only, and a 404 for another company or a made-up center', function (): void {
    $cora = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'user_id' => $cora->id]);

    $this->actingAs($cora);
    seatingInspection()->assertOk()->assertInertia(fn (Assert $page) => $page->where('dossierHref', route('tenant.seating.dossier', [$this->tenant, $this->center->id])));
    seatingInspection(WorkCenter::factory()->for($this->tenant)->create())->assertNotFound();
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));
    seatingInspection(WorkCenter::factory()->create())->assertNotFound();
});

it('reads the page in a fixed number of queries', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    $this->expectsDatabaseQueryCount(24);
    seatingInspection()->assertOk();
});
