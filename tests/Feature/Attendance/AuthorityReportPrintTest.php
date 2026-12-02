<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Http\Controllers\ReportController;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Support\PrintableReport;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;

mutates(ReportController::class, PrintableReport::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López', 'job_title' => 'Operadora']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);

    foreach ([[MarkType::Start, '2027-01-25 08:00'], [MarkType::End, '2027-01-25 19:00']] as [$type, $local]) {
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), 'latitude' => '19.432712', 'longitude' => '-99.133298']);
    }
});

function printUrl(object $test, array $query = []): string
{
    return route('tenant.attendance.report.print', ['acme', 'center' => $test->plant->id, 'from' => '2027-01-25', 'to' => '2027-01-31', ...$query]);
}

it('gives RH a sheet to print with the whole period of a center, person by person', function (): void {
    $this->actingAs($this->hr)->get(printUrl($this))
        ->assertOk()
        ->assertSee('Registro electrónico de jornada')
        ->assertSee('Planta Norte')
        ->assertSee('Ana López')
        ->assertSee('Operadora')
        ->assertSee('lun 25 ene')
        ->assertSee('08:00')
        ->assertSee('19:00')
        ->assertSee('11 h')
        ->assertSee('Sin confirmar')
        ->assertSee('Página', false)
        ->assertSee('size: letter landscape', false)
        ->assertSee('<style nonce=', false)
        ->assertDontSee('19.432712')
        ->assertDontSee('-99.133298');
});

it('prints every person of the center, not only the first page of the screen', function (): void {
    foreach (range(1, 30) as $n) {
        $person = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => sprintf('Persona %02d', $n)]);
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::Start, 'marked_at' => CarbonImmutable::parse('2027-01-26 08:00', 'America/Mexico_City')->utc()]);
    }

    $this->actingAs($this->hr)->get(printUrl($this))
        ->assertSee('Persona 30')
        ->assertSee('31 personas');
});

it('writes who took the sheet to the audit trail', function (): void {
    $this->actingAs($this->hr)->get(printUrl($this))->assertOk();

    $this->assertDatabaseHas('audit_entries', ['event' => 'attendance.report_exported', 'metadata->format' => 'print', 'metadata->work_center_id' => $this->plant->id]);
});

it('refuses a viewer, another company\'s center and a period too long for a sheet', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(printUrl($this))->assertForbidden();

    $other = Tenant::factory()->create();
    $foreign = WorkCenter::factory()->for($other)->create();
    $this->actingAs($this->hr)->get(printUrl($this, ['center' => $foreign->id]))->assertNotFound();

    $this->actingAs($this->hr)->get(printUrl($this, ['from' => '2026-10-01']))->assertStatus(422);
});

it('links the sheet from the report page, only when the period fits on screen', function (): void {
    $this->actingAs($this->hr)->get(route('tenant.attendance.report', ['acme', 'center' => $this->plant->id, 'from' => '2027-01-25', 'to' => '2027-01-31']))
        ->assertInertia(fn ($page) => $page->where('printUrl', printUrl($this)));

    $this->actingAs($this->hr)->get(route('tenant.attendance.report', ['acme', 'center' => $this->plant->id, 'from' => '2026-06-01', 'to' => '2027-01-31']))
        ->assertInertia(fn ($page) => $page->where('printUrl', null));
});
