<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Http\Controllers\ReportController;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Support\AuthorityJson;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;

mutates(AuthorityJson::class, ReportController::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'legal_name' => 'Autopartes Acme, S.A. de C.V.', 'rfc' => 'AAC010101AB1', 'employer_registration' => 'Y5412345101']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López', 'job_title' => 'Operadora']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->processState = [ignore_user_abort() === 1, (int) ini_get('max_execution_time')];
});

afterEach(function (): void {
    [$abort, $timeLimit] = $this->processState;
    ignore_user_abort($abort);
    set_time_limit($timeLimit);
});

/** A mark of `$person` at a local time of Mexico City, with a device of theirs at a known place. */
function jsonMark(Employee $person, MarkType $type, string $local): AttendanceMark
{
    return AttendanceMark::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => $type,
        'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), 'latitude' => '19.432712', 'longitude' => '-99.133298',
        'credential_id' => WorkerCredential::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id])->id,
    ]);
}

/** @param array<string, string> $query */
function jsonUrl(array $query = [], string $tenant = 'acme'): string
{
    return route('tenant.attendance.report.json', [$tenant, 'center' => test()->plant->id, 'from' => '2027-01-04', 'to' => '2027-01-10', ...$query]);
}

it('lives at /admin/{company}/attendance/report/json', function (): void {
    expect(route('tenant.attendance.report.json', 'acme', absolute: false))->toBe('/admin/acme/attendance/report/json');
});

it('gives the employer, the center, the period and one entry per person-day, the same data as the CSV (Séptima V)', function (): void {
    resolve(IdentityDocuments::class)->record($this->ana->id, new IdentityDocumentsData('HEGG560427MVZRRL04', null, null));
    jsonMark($this->ana, MarkType::Start, '2027-01-05 08:00');
    jsonMark($this->ana, MarkType::BreakStart, '2027-01-05 12:00');
    jsonMark($this->ana, MarkType::BreakEnd, '2027-01-05 12:30');
    jsonMark($this->ana, MarkType::End, '2027-01-05 17:30');
    $this->actingAs($this->hr);

    $response = $this->get(jsonUrl())->assertOk()
        ->assertHeader('Content-Type', 'application/json; charset=UTF-8')
        ->assertHeader('Content-Disposition', 'attachment; filename=registro-jornada-planta-norte-2027-01-04-2027-01-10.json');
    $report = json_decode($response->streamedContent(), true, flags: JSON_THROW_ON_ERROR);

    expect($report)->toEqual([
        'format' => 'registro-jornada/1',
        'employer' => ['legalName' => 'Autopartes Acme, S.A. de C.V.', 'rfc' => 'AAC010101AB1', 'employerRegistration' => 'Y5412345101'],
        'workCenter' => ['name' => 'Planta Norte', 'address' => $this->plant->address()],
        'period' => ['from' => '2027-01-04', 'to' => '2027-01-10'],
        'days' => [[
            'person' => ['name' => 'Ana López', 'curp' => 'HEGG560427MVZRRL04', 'jobTitle' => 'Operadora'],
            'date' => '2027-01-05', 'start' => '08:00', 'end' => '17:30', 'endDate' => '2027-01-05', 'timezone' => 'UTC−06:00 · America/Mexico_City',
            'breakMinutes' => 30, 'workedMinutes' => 540, 'ordinaryMinutes' => 480, 'doubleMinutes' => 60, 'tripleMinutes' => 0, 'restDayMinutes' => 0,
            'evidence' => 'Fuerte', 'corrections' => [], 'confirmation' => 'sin confirmar', 'weekDigest' => null, 'flags' => [], 'absence' => null,
            'offlineReviews' => [], 'overtimeApproval' => null,
        ]],
    ]);
});

it('writes an empty list of days and a person without a CURP as null, and the employer without a registration as null', function (): void {
    $this->tenant->forceFill(['employer_registration' => null])->save();
    jsonMark($this->ana, MarkType::Start, '2027-01-05 08:00');
    $this->actingAs($this->hr);

    $first = json_decode($this->get(jsonUrl())->streamedContent(), true, flags: JSON_THROW_ON_ERROR);
    $empty = json_decode($this->get(jsonUrl(['from' => '2027-01-11', 'to' => '2027-01-12']))->streamedContent(), true, flags: JSON_THROW_ON_ERROR);

    expect($first['employer']['employerRegistration'])->toBeNull()
        ->and($first['days'][0]['person']['curp'])->toBeNull()
        ->and($first['days'][0]['end'])->toBeNull()
        ->and($empty['days'])->toBe([]);
});

it('never carries where a mark was taken nor the device', function (): void {
    $mark = jsonMark($this->ana, MarkType::Start, '2027-01-05 08:00');
    $this->actingAs($this->hr);

    expect($this->get(jsonUrl())->streamedContent())->not->toContain('19.43')->not->toContain('99.13')->not->toContain((string) $mark->credential_id);
});

it('goes to the audit trail as an export in JSON', function (): void {
    $this->actingAs($this->hr);

    $this->get(jsonUrl())->streamedContent();

    expect(AuditEntry::query()->sole())->event->toBe('attendance.report_exported')
        ->metadata->toMatchArray(['action' => 'export', 'format' => 'json', 'work_center_id' => $this->plant->id, 'from' => '2027-01-04', 'to' => '2027-01-10']);
});

it('refuses a viewer and answers 404 to a center of another company', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));
    $this->get(jsonUrl())->assertForbidden();

    $this->actingAs($this->hr);
    $this->get(jsonUrl(['center' => WorkCenter::factory()->for(Tenant::factory()->create())->create()->id]))->assertNotFound();
});

it('takes the same longest period as the CSV', function (): void {
    $this->actingAs($this->hr);

    $this->get(jsonUrl(['from' => '2027-01-01', 'to' => '2028-01-01']))->assertOk();
    $this->from('/admin/acme/attendance')->get(jsonUrl(['from' => '2027-01-01', 'to' => '2028-01-02']))->assertSessionHasErrors('to');
});
