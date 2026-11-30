<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Seating\Models\PositionAssignment;
use App\Modules\Seating\Models\PreventiveMeasure;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Seating\Models\Seat;
use App\Modules\Seating\Models\SeatingDocument;
use App\Modules\Seating\Models\SeatingProfile;
use App\Modules\Seating\Models\SeatReport;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Seating\Support\CenterBoard;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

mutates(CenterBoard::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-02 17:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->where = ['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id];
    $this->url = route('tenant.seating.center', [$this->tenant, $this->center->id]);
});

/** A position with `$people` people in it and a signed assessment for each, so every list has something. */
function fillCenter(object $test, int $positions, int $people): void
{
    SeatingProfile::query()->exists() || SeatingProfile::factory()->create($test->where);

    for ($index = 0; $index < $positions; $index++) {
        $position = StandingPosition::factory()->create($test->where);
        Seat::factory()->create($test->where + ['position_id' => $position->id, 'quantity' => 2]);

        for ($person = 0; $person < $people; $person++) {
            $employee = Employee::factory()->create(['tenant_id' => $test->tenant->id, 'work_center_id' => $test->center->id]);
            PositionAssignment::factory()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $employee->id, 'position_id' => $position->id]);
            RiskAssessment::factory()->signed()->create($test->where + ['employee_id' => $employee->id, 'position_id' => $position->id, 'signed_at' => '2026-10-02 12:00:00']);
        }
    }
}

it('gives the thirteen requirements with their state, count and date, and a summary', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->has('requirements', 13)
        ->where('requirements.0', ['key' => 'r1', 'number' => 'R1', 'label' => 'Sector declarado y puestos con su Figura 1', 'tab' => 'positions', 'state' => 'missing', 'stateLabel' => 'Falta', 'count' => 1, 'since' => null, 'reason' => null])
        ->where('requirements', fn ($rows) => collect($rows)->pluck('key')->all() === array_map(fn (int $number): string => "r{$number}", range(1, 13)))
        ->where('requirements', fn ($rows) => collect($rows)->map(fn (array $row): array => [$row['label'], $row['tab']])->all() === [
            ['Sector declarado y puestos con su Figura 1', 'positions'],
            ['Evaluación vigente de cada persona que trabaja de pie', 'people'],
            ['Acta de cada evaluación firmada', 'people'],
            ['Asientos en cada puesto', 'inventory'],
            ['Asiento de descanso en un área designada', 'inventory'],
            ['Asientos fuera del puesto señalizados', 'inventory'],
            ['Medida para cada evaluación Media o Alta', 'plan'],
            ['Confirmación de cada persona evaluada', 'people'],
            ['Canalización de quien tiene malestares', 'people'],
            ['Reglamento interior firmado, depositado y repartido', 'regulation'],
            ['Acuerdo de pausas en cada puesto con asiento aparte', 'plan'],
            ['Diagnóstico y programa de seguridad y salud', 'documents'],
            ['Integrantes de la Comisión asignados al centro', null],
        ])
        ->where('summary', ['met' => 0, 'warning' => 0, 'missing' => 4, 'pending' => 9, 'notApplicable' => 0]));
});

// C-03: «No aplica» says why, as the dossier does: the declaration that nobody stands, or that no position has result B or C.
it('says why a requirement does not apply', function (): void {
    SeatingProfile::factory()->create($this->where + ['no_standing_positions' => true]);

    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->where('requirements', fn ($rows): bool => collect($rows)->whereIn('key', ['r2', 'r4', 'r10', 'r12', 'r13'])->every(fn (array $row): bool => $row['state'] === 'not_applicable' && $row['reason'] === 'El centro declaró que nadie trabaja de pie'))
        ->where('requirements.0.reason', null));

    SeatingProfile::query()->update(['no_standing_positions' => false]);
    StandingPosition::factory()->create($this->where);

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->where('requirements.4.state', 'not_applicable')
        ->where('requirements.4.reason', 'Ningún puesto con resultado B o C'));
});

it('carries the date a requirement has been waiting since, written as a day', function (): void {
    fillCenter($this, 1, 1);
    RiskAssessment::query()->update(['reassessment_due' => true]);

    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->where('requirements.1.key', 'r2')
        ->where('requirements.1.state', 'warning')
        ->where('requirements.1.count', 1)
        ->where('requirements.1.since', '2026-10-02'));
});

it('writes the day a requirement has waited since in Mexico City time, not UTC', function (): void {
    fillCenter($this, 1, 0);
    $position = StandingPosition::query()->firstOrFail();
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    PositionAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $employee->id, 'position_id' => $position->id]);
    // 22:00 of the 1st in Mexico City is already the 2nd in UTC.
    RiskAssessment::factory()->signed()->create($this->where + ['employee_id' => $employee->id, 'position_id' => $position->id, 'signed_at' => '2026-10-02 04:00:00', 'reassessment_due' => true]);

    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->where('requirements.1.since', '2026-10-01'));
});

it('shows each role the tabs it may open, with how many each holds', function (TenantRole $role, array $tabs): void {
    fillCenter($this, 2, 2);
    PreventiveMeasure::factory()->create($this->where + ['position_id' => StandingPosition::query()->firstOrFail()->id]);
    SeatingDocument::factory()->count(3)->create($this->where);
    SeatReport::factory()->create($this->where);
    $user = memberOf($this->tenant, $role);
    CommitteeAssignment::factory()->create($this->where + ['user_id' => $user->id]);

    $this->actingAs($user)->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->where('tabs', fn ($found) => collect($found)->map(fn ($tab) => [$tab['key'], $tab['count']])->all() === $tabs));
})->with([
    'owner' => [TenantRole::Owner, [['positions', 2], ['people', 4], ['inventory', 2], ['reports', 1], ['plan', 1], ['regulation', null], ['documents', 3], ['survey', null]]],
    'hr' => [TenantRole::Hr, [['positions', 2], ['people', 4], ['inventory', 2], ['reports', 1], ['plan', 1], ['regulation', null], ['documents', 3], ['survey', null]]],
    'committee' => [TenantRole::Committee, [['positions', 2], ['people', 4], ['inventory', 2], ['reports', 1], ['plan', 1], ['regulation', null], ['documents', 3]]],
    'viewer' => [TenantRole::Viewer, [['positions', 2], ['inventory', 2]]],
]);

it('shows the viewer counts only, never a name', function (): void {
    fillCenter($this, 1, 2);
    $name = Employee::query()->first()->name ?? throw new LogicException('Someone is needed.');

    $response = $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get($this->url)->assertOk();

    expect((string) json_encode($response->viewData('page')['props']))->not->toContain($name);
});

it('asserts the query count of the center page', function (): void {
    fillCenter($this, 2, 3);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));
    $this->get($this->url)->assertOk();
    DB::enableQueryLog();
    $this->get($this->url)->assertOk();
    $small = count(DB::getQueryLog());
    DB::flushQueryLog();

    fillCenter($this, 6, 6);
    DB::flushQueryLog();
    $this->get($this->url)->assertOk();

    // More positions, people and seats, the same queries: no query depends on how many there are.
    expect(count(DB::getQueryLog()))->toBe($small);

    $this->expectsDatabaseQueryCount($small);
    $this->get($this->url)->assertOk();
});
