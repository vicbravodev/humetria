<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Actions\SavePersonCenters;
use App\Modules\Attendance\Http\Controllers\PersonCentersController;
use App\Modules\Attendance\Http\Requests\PersonCentersRequest;
use App\Modules\Attendance\Listeners\DropBaseFromVisits;
use App\Modules\Attendance\Models\AttendancePersonCenter;
use App\Modules\Attendance\Support\PersonCenters;
use App\Modules\Organization\Events\EmployeeMoved;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

mutates(SavePersonCenters::class, PersonCentersController::class, PersonCentersRequest::class, PersonCenters::class, DropBaseFromVisits::class);

/*
 * People who mark in several centers (criterio 4.2, enmienda B): besides their base center, the one of their record, RH
 * enables up to 3 more. Never the base, never one twice, never an archived center nor one of another company.
 */
beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->south = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Sur']);
    $this->offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas']);
    $this->store = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Tienda']);
    $this->depot = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Bodega']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

/** @param  list<string>  $centers */
function saveCentersOf(string $employeeId, array $centers): TestResponse
{
    return test()->put(route('tenant.attendance.people.centers', ['acme', $employeeId]), ['centers' => $centers]);
}

it('lets whoever manages attendance enable up to three more centers, in the order chosen, to the audit trail with ids', function (): void {
    Log::spy();
    $this->actingAs($this->hr)->from('/');

    saveCentersOf($this->ana->id, [$this->south->id, $this->offices->id, $this->store->id])
        ->assertRedirect('/')
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Ana López ya puede marcar en 3 centros además de Planta Norte.']);

    expect(PersonCenters::of($this->ana->id, $this->plant->id))->toBe([$this->south->id, $this->offices->id, $this->store->id]);
    $entry = AuditEntry::query()->where('event', 'attendance.person_centers_saved')->sole();
    expect($entry->metadata)->toEqual(['employee_id' => $this->ana->id, 'before' => [], 'after' => [$this->south->id, $this->offices->id, $this->store->id]]);
    Log::shouldHaveReceived('info')->once()->with('attendance.person_centers_saved', ['employee_id' => $this->ana->id, 'count' => 3]);

    // Saving another list replaces it, and the trail keeps what there was.
    saveCentersOf($this->ana->id, [$this->offices->id])->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Ana López ya puede marcar en 1 centro además de Planta Norte.']);
    expect(PersonCenters::of($this->ana->id, $this->plant->id))->toBe([$this->offices->id])
        ->and(AuditEntry::query()->where('event', 'attendance.person_centers_saved')->latest('id')->first()?->metadata)
        ->toEqual(['employee_id' => $this->ana->id, 'before' => [$this->south->id, $this->offices->id, $this->store->id], 'after' => [$this->offices->id]]);

    // And none leaves only the base.
    saveCentersOf($this->ana->id, [])->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Ana López ya marca solo en Planta Norte.']);
    expect(AttendancePersonCenter::query()->count())->toBe(0);
});

it('takes a form sent with no center chosen as leaving only the base: a form sends no empty list', function (): void {
    AttendancePersonCenter::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->south->id]);
    $this->actingAs($this->hr);

    $this->put(route('tenant.attendance.people.centers', ['acme', $this->ana->id]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Ana López ya marca solo en Planta Norte.']);
    expect(AttendancePersonCenter::query()->count())->toBe(0);
});

it('refuses a fourth center, one twice, the base, an archived center and one of another company, and keeps what there was', function (Closure $centers, string $message): void {
    $this->actingAs($this->hr);
    AttendancePersonCenter::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->south->id]);

    saveCentersOf($this->ana->id, $centers($this))->assertSessionHasErrors(['centers' => $message]);

    expect(PersonCenters::of($this->ana->id, $this->plant->id))->toBe([$this->south->id])
        ->and(AuditEntry::query()->count())->toBe(0);
})->with([
    'four' => [fn (object $test): array => [$test->south->id, $test->offices->id, $test->store->id, $test->depot->id], 'Elige a lo más 3 centros además del suyo.'],
    'twice' => [fn (object $test): array => [$test->south->id, $test->south->id], 'Elige cada centro una sola vez.'],
    'the base' => [fn (object $test): array => [$test->plant->id], SavePersonCenters::NOT_BASE],
    'archived' => [fn (object $test): array => [WorkCenter::factory()->for($test->tenant)->archived()->create()->id], SavePersonCenters::NOT_AVAILABLE],
    'of another company' => [fn (object $test): array => [WorkCenter::factory()->create()->id], SavePersonCenters::NOT_AVAILABLE],
]);

it('is only for whoever manages attendance; whoever only reads is refused before anything is read', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

    saveCentersOf($this->ana->id, [$this->south->id])->assertForbidden();
    expect(AttendancePersonCenter::query()->count())->toBe(0);
});

it('finds nobody of another company', function (): void {
    $this->actingAs($this->hr);
    $foreign = EmployeeFactory::new()->create();

    saveCentersOf($foreign->id, [])->assertNotFound();
});

it('leaves out the base and every archived center when reading, so a stale row never counts', function (): void {
    AttendancePersonCenter::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->south->id]);
    AttendancePersonCenter::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->offices->id]);
    $this->offices->update(['archived_at' => now()]);

    $nobody = (string) Str::uuid();

    expect(PersonCenters::of($this->ana->id, $this->plant->id))->toBe([$this->south->id])
        ->and(PersonCenters::of($this->ana->id, $this->south->id))->toBe([])
        ->and(PersonCenters::forMany([$this->ana->id => $this->plant->id, $nobody => $this->plant->id]))->toBe([$this->ana->id => [$this->south->id], $nobody => []])
        ->and(PersonCenters::forMany([]))->toBe([]);
});

it('drops a center from the list once it becomes the person\'s base, and keeps the rest', function (): void {
    AttendancePersonCenter::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->south->id]);
    AttendancePersonCenter::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->offices->id]);

    $this->ana->update(['work_center_id' => $this->south->id]);
    event(new EmployeeMoved($this->tenant->id, $this->ana->id, $this->plant->id, $this->south->id));

    expect(AttendancePersonCenter::query()->pluck('work_center_id')->all())->toBe([$this->offices->id])
        ->and(PersonCenters::of($this->ana->id, $this->south->id))->toBe([$this->offices->id]);
});

it('keeps at most one row per person and center, and at most three per person, in the database', function (): void {
    AttendancePersonCenter::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->south->id, 'slot' => 1]);

    expect(fn () => AttendancePersonCenter::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->south->id, 'slot' => 2]))
        ->toThrow(Illuminate\Database\UniqueConstraintViolationException::class);
    expect(fn () => AttendancePersonCenter::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->offices->id, 'slot' => 4]))
        ->toThrow(Illuminate\Database\QueryException::class);
});
