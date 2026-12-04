<?php

declare(strict_types=1);

use App\Modules\Attendance\Http\Controllers\AttendanceController;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Support\AttendancePages;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Organization\EmployeeFactory;
use Inertia\Testing\AssertableInertia;

mutates(AttendanceController::class, AttendancePages::class);

/** The queries of the page of centers, however many centers, people, zones or screens. */
const CENTERS_PAGE_QUERIES = 19;

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->office = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas']);
    AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'latitude' => 19.432712, 'longitude' => -99.133298]);
    EmployeeFactory::new()->count(2)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    EmployeeFactory::new()->count(2)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]);
    EmployeeFactory::new()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    WorkCenter::factory()->for($this->tenant)->archived()->create(['name' => 'Cerrado']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

function centersUrl(array $query = []): string
{
    return route('tenant.attendance.centers', ['acme', ...$query]);
}

it('shows RH the centers in use, their people, zones and screens, and how they mark, without where a zone is', function (): void {
    $this->actingAs($this->hr);

    $response = $this->get(centersUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('attendance/centers')
        ->where('requiresQr', true)
        ->where('centers.total', 2)
        ->where('centers.per_page', 25)
        ->where('centers.data.0', ['id' => $this->office->id, 'name' => 'Oficinas', 'people' => 2, 'zones' => 0, 'screens' => 0, 'mode' => 'company', 'requiresQr' => true, 'ownRules' => 0])
        ->where('centers.data.1', ['id' => $this->plant->id, 'name' => 'Planta Norte', 'people' => 2, 'zones' => 1, 'screens' => 0, 'mode' => 'company', 'requiresQr' => true, 'ownRules' => 0]));

    expect($response->getContent())->not->toContain('19.4327')->not->toContain('latitude')->not->toContain('longitude');
});

it('counts a screen that shows the code, not one revoked nor one opened but never seen', function (): void {
    KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'activated_at' => now(), 'last_seen_at' => now()]);
    KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'activated_at' => now(), 'last_seen_at' => now(), 'revoked_at' => now()]);
    // A chat's link preview opened its link: activated, never seen.
    KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'activated_at' => now()]);
    $this->actingAs($this->hr);

    $this->get(centersUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('centers.data.1.screens', 1));
});

it('says which centers mark in the field', function (): void {
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]);
    $this->actingAs($this->hr);

    $this->get(centersUrl())->assertInertia(fn (AssertableInertia $page) => $page
        ->where('centers.data.0.mode', 'field')
        ->where('centers.data.1.mode', 'company'));
});

it('says how many rules of its own each center applies and whether its rules ask for the QR (criterio 4.1, v0.13)', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true]);
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => 'company', 'require_qr_onsite' => false, 'out_of_zone' => 'allow_and_flag']);
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id, 'mode' => 'field', 'require_qr_onsite' => false]);
    $this->actingAs($this->hr);

    $this->get(centersUrl())->assertInertia(fn (AssertableInertia $page) => $page
        // In the field none applies.
        ->where('centers.data.0.ownRules', 0)
        ->where('centers.data.1.ownRules', 2)->where('centers.data.1.requiresQr', false));

    AttendancePolicy::query()->update(['centers_may_override' => false]);

    $this->get(centersUrl())->assertInertia(fn (AssertableInertia $page) => $page
        ->where('centers.data.1.ownRules', 0)->where('centers.data.1.requiresQr', true));
});

it('pages the centers 25 at a time', function (): void {
    WorkCenter::factory()->for($this->tenant)->count(24)->create();
    $this->actingAs($this->hr);

    $this->get(centersUrl(['centers' => 2]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('centers.total', 26)->has('centers.data', 1)->where('centers.current_page', 2));
});

it('reads the page in the same number of queries, however many centers', function (int $more): void {
    foreach (WorkCenter::factory()->for($this->tenant)->count($more)->create() as $center) {
        AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id]);
        KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id, 'activated_at' => now(), 'last_seen_at' => now()]);
        EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id]);
    }
    $this->actingAs($this->hr);

    $this->expectsDatabaseQueryCount(CENTERS_PAGE_QUERIES);
    $this->get(centersUrl())->assertOk();
})->with(['a few' => [0], 'many more' => [20]]);

it('lets a viewer read it', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

    $this->get(centersUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('centers.total', 2));
});

it('keeps the committee out', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Committee));

    $this->get(centersUrl())->assertForbidden();
});

it('answers 404 to a union account', function (): void {
    $union = Tenant::factory()->union()->create();
    $this->actingAs(memberOf($union, TenantRole::Owner));

    $this->get(route('tenant.attendance.centers', $union->slug))->assertNotFound();
});

it('never lists the centers of another company', function (): void {
    $globex = Tenant::factory()->create();
    WorkCenter::factory()->for($globex)->create();
    workIn($this->tenant);
    $this->actingAs($this->hr);

    $this->get(centersUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('centers.total', 2));
});

it('sends a guest to sign in', function (): void {
    $this->get(centersUrl())->assertRedirect(route('company.login', 'acme'));
});
