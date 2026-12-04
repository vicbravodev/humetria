<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Actions\ViewMarkLocation;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Http\Controllers\MarkLocationController;
use App\Modules\Attendance\Http\Requests\MarkLocationRequest;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Organization\EmployeeFactory;

mutates(ViewMarkLocation::class, MarkLocationController::class, MarkLocationRequest::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->zone = AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id, 'name' => 'Zona almacén A', 'latitude' => 19.432712, 'longitude' => -99.133298, 'radius_m' => 60]);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id]);
    $this->mark = AttendanceMark::factory()->create([
        'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $plant->id, 'method' => MarkMethod::QrAndGeofence,
        'zone_id' => $this->zone->id, 'latitude' => '19.432791', 'longitude' => '-99.133377', 'accuracy_m' => 7.6, 'distance_m' => 11.25,
    ]);
});

function locationUrl(string $mark): string
{
    return route('tenant.attendance.marks.location', ['acme', $mark]);
}

it('gives whoever manages the registro the point of a mark and its zone, and writes who looked at whose to the audit trail with ids only', function (): void {
    $hr = memberOf($this->tenant, TenantRole::Hr);

    $response = $this->actingAs($hr)->getJson(locationUrl($this->mark->id))->assertOk()
        ->assertExactJson([
            'latitude' => 19.432791, 'longitude' => -99.133377, 'accuracy' => 8,
            'zone' => ['name' => 'Zona almacén A', 'latitude' => 19.432712, 'longitude' => -99.133298, 'radius' => 60],
        ]);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $entry = AuditEntry::query()->where('event', 'attendance.location_viewed')->sole();
    expect($entry->metadata)->toBe(['mark_id' => $this->mark->id, 'employee_id' => $this->ana->id])
        ->and($entry->actor_id)->toBe($hr->id)
        ->and(json_encode($entry->metadata, JSON_THROW_ON_ERROR))->not->toContain('19.43')->not->toContain('99.13');
});

it('gives the point of a mark taken out of every zone with no zone', function (): void {
    $out = AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->ana->work_center_id, 'method' => MarkMethod::Qr, 'latitude' => '19.5', 'longitude' => '-99.2', 'accuracy_m' => null, 'distance_m' => 900]);

    $this->actingAs(memberOf($this->tenant, TenantRole::Owner))->getJson(locationUrl($out->id))->assertOk()
        ->assertExactJson(['latitude' => 19.5, 'longitude' => -99.2, 'accuracy' => null, 'zone' => null]);
});

it('is closed to whoever only reads the registro, and writes nothing', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->getJson(locationUrl($this->mark->id))->assertForbidden();

    expect(AuditEntry::query()->where('event', 'attendance.location_viewed')->count())->toBe(0);
});

it('is a 404 for a mark of another company, one with no point, or one that does not exist, and writes nothing', function (): void {
    $hr = memberOf($this->tenant, TenantRole::Hr);
    $other = AttendanceMark::factory()->create(['latitude' => '19.1', 'longitude' => '-99.1']);
    $unlocated = AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->ana->work_center_id, 'method' => MarkMethod::TrustedBrowser]);
    $this->actingAs($hr);

    $this->getJson(locationUrl($other->id))->assertNotFound();
    $this->getJson(locationUrl($unlocated->id))->assertNotFound();
    $this->getJson(locationUrl('9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c'))->assertNotFound();
    $this->get('/admin/acme/attendance/marks/not-an-id/location')->assertNotFound();

    expect(AuditEntry::query()->where('event', 'attendance.location_viewed')->count())->toBe(0);
});
