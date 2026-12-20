<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Http\Controllers\ReportController;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\AuthorityCsv;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\MarkReviewFactory;
use Database\Factories\Attendance\OvertimeDecisionFactory;
use Database\Factories\Organization\EmployeeFactory;
use Tests\Support\OfflineDeliveries;

mutates(ReportController::class, AuthorityCsv::class);

/** The CSV's header row, as a spreadsheet reads it. */
const AUTHORITY_CSV_HEADER = 'Razón social,RFC del patrón,Registro patronal,Persona,CURP,Puesto,Fecha,Inicio,Fin,Fecha de fin,Zona horaria,Pausas (min),Trabajado (min),Trabajado (h:mm),Ordinarias (min),Ordinarias (h:mm),'
    .'Extra doble (min),Extra doble (h:mm),Extra triple (min),Extra triple (h:mm),Día de descanso (min),Día de descanso (h:mm),'
    .'Evidencia,Correcciones,Detalle de correcciones,Conformidad,Huella de la semana confirmada,Avisos,Ausencia,Revisión sin conexión,Revisó,Revisada el,Autorización de extra';

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'legal_name' => 'Autopartes Acme, S.A. de C.V.', 'rfc' => 'AAC010101AB1']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López', 'job_title' => 'Operadora']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    // A download sets these for the whole PHP process: put back after each test.
    $this->processState = [ignore_user_abort() === 1, (int) ini_get('max_execution_time')];
});

afterEach(function (): void {
    [$abort, $timeLimit] = $this->processState;
    ignore_user_abort($abort);
    set_time_limit($timeLimit);
});

/** A mark of `$person` at a local time of Mexico City, taken with a device of theirs at the plant's door. */
function csvMark(Employee $person, MarkType $type, string $local): AttendanceMark
{
    return AttendanceMark::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => $type,
        'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), 'latitude' => '19.432712', 'longitude' => '-99.133298',
        'accuracy_m' => 12.5, 'distance_m' => 11.25,
        'credential_id' => WorkerCredential::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id])->id,
    ]);
}

function exportUrl(array $query, string $tenant = 'acme'): string
{
    return route('tenant.attendance.report.export', [$tenant, ...$query]);
}

/** The period of the first full week of 2027 in the plant. */
function plantWeek(object $test, array $query = []): array
{
    return ['center' => $test->plant->id, 'from' => '2027-01-04', 'to' => '2027-01-10', ...$query];
}

describe('the file', function (): void {
    it('gives a spreadsheet one row per person-day, with local dates and times, minutes and h:mm', function (): void {
        // 23:50 in Mexico City is 05:50 UTC of Thursday: the day is Wednesday's.
        csvMark($this->ana, MarkType::Start, '2027-01-06 23:50');
        csvMark($this->ana, MarkType::BreakStart, '2027-01-07 03:00');
        csvMark($this->ana, MarkType::BreakEnd, '2027-01-07 03:30');
        csvMark($this->ana, MarkType::End, '2027-01-07 08:20');
        $original = csvMark($this->ana, MarkType::Start, '2027-01-08 08:15');
        AttendanceMark::factory()->correcting($original)->create(['marked_at' => CarbonImmutable::parse('2027-01-08 08:00', 'America/Mexico_City')->utc(), 'reason' => 'Llegó a las 8, el lector falló.']);
        WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2027-01-04']);
        $this->actingAs($this->hr);

        $response = $this->get(exportUrl(plantWeek($this)))->assertOk();

        expect($response->streamedContent())->toBe("\u{FEFF}".AUTHORITY_CSV_HEADER."\n"
            .'"Autopartes Acme, S.A. de C.V.",AAC010101AB1,,Ana López,,Operadora,2027-01-06,23:50,08:20,2027-01-07,UTC−06:00 · America/Mexico_City,30,480,8:00,480,8:00,0,0:00,0,0:00,0,0:00,Fuerte,0,,objetada,,,,,,,'."\n"
            .'"Autopartes Acme, S.A. de C.V.",AAC010101AB1,,Ana López,,Operadora,2027-01-08,08:00,,,UTC−06:00 · America/Mexico_City,0,0,0:00,0,0:00,0,0:00,0,0:00,0,0:00,Corregida,1,"hora corregida de 08:15 a 08:00 (por RH): Llegó a las 8, el lector falló.",objetada,,Sin marca de fin,,,,,'."\n");
    });

    it('names the employer by legal name, RFC and the center\'s employer registration, and each person by their CURP (Disposiciones de la STPS, Cuarta II y III)', function (): void {
        $this->plant->update(['employer_registration' => 'Y5412345101']);
        resolve(IdentityDocuments::class)->record($this->ana->id, new IdentityDocumentsData('HEGG560427MVZRRL04', null, null));
        $luis = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Luis Mora', 'job_title' => 'Almacenista']);
        csvMark($this->ana, MarkType::Start, '2027-01-05 08:00');
        csvMark($luis, MarkType::Start, '2027-01-05 08:00');
        $this->actingAs($this->hr);

        $lines = explode("\n", $this->get(exportUrl(plantWeek($this)))->streamedContent());

        expect($lines[1])->toStartWith('"Autopartes Acme, S.A. de C.V.",AAC010101AB1,Y5412345101,Ana López,HEGG560427MVZRRL04,Operadora,2027-01-05,08:00,')
            ->and($lines[2])->toStartWith('"Autopartes Acme, S.A. de C.V.",AAC010101AB1,Y5412345101,Luis Mora,,Almacenista,2027-01-05,08:00,');
    });

    it('says Vacaciones or Permiso on a day of an approved absence, never the type of the leave, and that the person marked in it', function (): void {
        $maternity = LeaveType::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Maternidad']);
        LeaveRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'starts_on' => '2027-01-05', 'ends_on' => '2027-01-05', 'working_days' => 1]);
        LeaveRequest::factory()->ofType($maternity)->approved()->create(['employee_id' => $this->ana->id, 'starts_on' => '2027-01-06', 'ends_on' => '2027-01-06', 'working_days' => 1]);
        foreach (['2027-01-05', '2027-01-06', '2027-01-07'] as $date) {
            csvMark($this->ana, MarkType::Start, "{$date} 08:00");
            csvMark($this->ana, MarkType::End, "{$date} 16:00");
        }
        $this->actingAs($this->hr);

        $lines = explode("\n", $this->get(exportUrl(plantWeek($this)))->streamedContent());

        expect($lines[1])->toEndWith(',Marcó durante una ausencia,Vacaciones,,,,')
            ->and($lines[2])->toEndWith(',Marcó durante una ausencia,Permiso,,,,')
            ->and($lines[3])->toEndWith(',sin confirmar,,,,,,,')
            ->and(implode("\n", $lines))->not->toContain('Maternidad');
    });

    it('gives a day away with no marks its own line, with no times nor hours (decisión del dueño, 2026-12-01)', function (): void {
        $maternity = LeaveType::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Maternidad']);
        LeaveRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'starts_on' => '2027-01-05', 'ends_on' => '2027-01-05', 'working_days' => 1]);
        LeaveRequest::factory()->ofType($maternity)->approved()->create(['employee_id' => $this->ana->id, 'starts_on' => '2027-01-06', 'ends_on' => '2027-01-06', 'working_days' => 1]);
        $this->actingAs($this->hr);

        expect($this->get(exportUrl(plantWeek($this)))->streamedContent())->toBe("\u{FEFF}".AUTHORITY_CSV_HEADER."\n"
            .'"Autopartes Acme, S.A. de C.V.",AAC010101AB1,,Ana López,,Operadora,2027-01-05,,,,,0,0,0:00,0,0:00,0,0:00,0,0:00,0,0:00,,0,,,,,Vacaciones,,,,'."\n"
            .'"Autopartes Acme, S.A. de C.V.",AAC010101AB1,,Ana López,,Operadora,2027-01-06,,,,,0,0,0:00,0,0:00,0,0:00,0,0:00,0,0:00,,0,,,,,Permiso,,,,'."\n");
    });

    it('puts the marks made without a connection in the «Avisos» column, with who signed and whether RH has verified them', function (): void {
        OfflineDeliveries::accepted($this->ana, '2027-01-05 08:00', qr: true);
        csvMark($this->ana, MarkType::End, '2027-01-05 16:00');
        $verified = OfflineDeliveries::accepted($this->ana, '2027-01-06 08:00');
        csvMark($this->ana, MarkType::End, '2027-01-06 16:00');
        MarkReviewFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'mark_id' => $verified->mark_id, 'reviewer_id' => $this->hr->id, 'created_at' => '2027-01-06 16:30:00']);
        $this->actingAs($this->hr);

        $lines = explode("\n", $this->get(exportUrl(plantWeek($this)))->streamedContent());

        expect($lines[1])->toContain(',Media,')->toEndWith(',Marcó sin conexión (firmó con su llave de acceso); Con marcas sin conexión por verificar,,,,,')
            ->and($lines[2])->toContain(',Básica,')->toEndWith(',Marcó sin conexión (firmó con su llave de acceso); Marca sin conexión verificada por RH,,Verificada (08:00),Miembro hr,2027-01-06 10:30,');
    });

    it('says in the «Avisos» column which center a day was visited, in the base center\'s file (criterio 6.1)', function (): void {
        AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::Start,
            'visit_center_id' => WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Tijuana'])->id,
            'marked_at' => CarbonImmutable::parse('2027-01-05 08:00', 'America/Mexico_City')->utc(),
        ]);
        csvMark($this->ana, MarkType::End, '2027-01-05 16:00');
        $this->actingAs($this->hr);

        expect(explode("\n", $this->get(exportUrl(plantWeek($this)))->streamedContent())[1])->toContain(',De visita en Oficinas Tijuana,');
    });

    it('says in the «Avisos» column that a day was marked at the center\'s tablet and the week confirmed with a badge and a PIN, never the badge (criterios 5.3 and 6.1)', function (): void {
        $badge = WorkerBadge::factory()->withCode('K7M2Q9XR4T8P')->withPin()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $kiosk = KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        foreach (['2027-01-05 08:00' => MarkType::Start, '2027-01-05 16:00' => MarkType::End] as $local => $type) {
            AttendanceMark::factory()->create([
                'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => $type,
                'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), 'method' => MarkMethod::KioskBadge, 'badge_id' => $badge->id, 'kiosk_id' => $kiosk->id,
            ]);
        }
        WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2027-01-04', 'status' => WeekStatus::Confirmed, 'confirmed_at' => now(), 'credential_id' => null, 'badge_id' => $badge->id, 'digest' => str_repeat('a', 64)]);
        $this->actingAs($this->hr);

        $content = $this->get(exportUrl(plantWeek($this)))->streamedContent();

        expect(explode("\n", $content)[1])->toContain(',Media,')->toContain(',Marcó en la tableta del centro; Semana confirmada con gafete y PIN,')
            ->and($content)->not->toContain('K7M2Q9XR4T8P')->not->toContain($badge->id);
    });

    it('says in the «Avisos» column that the person accepted the agreement with a badge and a PIN, never the badge (criterio 6.1)', function (): void {
        $badge = agreementAcceptedWithBadge($this->ana->id);
        csvMark($this->ana, MarkType::Start, '2027-01-05 08:00');
        csvMark($this->ana, MarkType::End, '2027-01-05 16:00');
        $this->actingAs($this->hr);

        $content = $this->get(exportUrl(plantWeek($this)))->streamedContent();

        expect(explode("\n", $content)[1])->toContain(',Acuerdo aceptado con gafete y PIN en la tableta del centro,')
            ->and($content)->not->toContain('K7M2Q9XR4T8P')->not->toContain($badge->id);
    });

    // Decisión del dueño, 2026-11-24: who reviewed each mark made without a connection, and when, goes in the file too.
    it('says who reviewed each mark made without a connection, what they decided and when, in three columns of their own', function (): void {
        $first = OfflineDeliveries::accepted($this->ana, '2027-01-05 08:00', qr: true);
        $last = OfflineDeliveries::accepted($this->ana, '2027-01-05 16:00', type: MarkType::End);
        $rosa = memberOf($this->tenant, TenantRole::Hr);
        $rosa->update(['name' => 'Rosa Revisora']);
        MarkReviewFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'mark_id' => $first->mark_id, 'reviewer_id' => $rosa->id, 'created_at' => '2027-01-06 16:30:00']);
        MarkReviewFactory::new()->incorrect('Nota privada de RH.')->createOne(['tenant_id' => $this->tenant->id, 'mark_id' => $last->mark_id, 'reviewer_id' => $this->hr->id, 'created_at' => '2027-01-07 01:05:00']);
        AttendanceMark::factory()->correcting(AttendanceMark::query()->findOrFail($last->mark_id))->create(['marked_at' => CarbonImmutable::parse('2027-01-05 17:00', 'America/Mexico_City')->utc(), 'reason' => 'Salió a las 17:00.']);
        $this->actingAs($this->hr);

        $content = $this->get(exportUrl(plantWeek($this)))->streamedContent();
        $lines = explode("\n", $content);

        expect($lines[0])->toEndWith(',Revisión sin conexión,Revisó,Revisada el,Autorización de extra')
            ->and($lines[1])->toEndWith(',Verificada (08:00); Incorrecta (16:00),Rosa Revisora; Miembro hr,2027-01-06 10:30; 2027-01-06 19:05,')
            ->and($content)->not->toContain('Nota privada');
    });

    it('says who judged a mark incorrect when RH voided it, on the day it was part of', function (): void {
        $delivery = OfflineDeliveries::accepted($this->ana, '2027-01-05 08:00', qr: true);
        csvMark($this->ana, MarkType::End, '2027-01-05 16:00');
        MarkReviewFactory::new()->incorrect()->createOne(['tenant_id' => $this->tenant->id, 'mark_id' => $delivery->mark_id, 'reviewer_id' => $this->hr->id, 'created_at' => '2027-01-06 16:30:00']);
        AttendanceMark::factory()->correcting(AttendanceMark::query()->findOrFail($delivery->mark_id))->create(['marked_at' => null, 'reason' => 'No estaba en la planta.']);
        $this->actingAs($this->hr);

        $lines = explode("\n", $this->get(exportUrl(plantWeek($this)))->streamedContent());

        expect($lines[1])->toEndWith(',Incorrecta (08:00),Miembro hr,2027-01-06 10:30,');
    });

    it('leaves the review columns empty on a mark nobody reviewed, and says the reviewer no longer has access when they left', function (): void {
        OfflineDeliveries::accepted($this->ana, '2027-01-05 08:00', qr: true);
        csvMark($this->ana, MarkType::End, '2027-01-05 16:00');
        $left = OfflineDeliveries::accepted($this->ana, '2027-01-06 08:00');
        csvMark($this->ana, MarkType::End, '2027-01-06 16:00');
        MarkReviewFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'mark_id' => $left->mark_id, 'reviewer_id' => User::factory()->create(['name' => 'Revisora Secreta'])->id, 'created_at' => '2027-01-07 16:30:00']);
        $this->actingAs($this->hr);

        $content = $this->get(exportUrl(plantWeek($this)))->streamedContent();
        $lines = explode("\n", $content);

        expect($lines[1])->toEndWith('por verificar,,,,,')
            ->and($lines[2])->toEndWith(',Verificada (08:00),Persona de RH (ya no tiene acceso),2027-01-07 10:30,')
            ->and($content)->not->toContain('Secreta');
    });

    it('says in its last column whether each day\'s overtime is authorized, not authorized or still to authorize, never the reason nor among the warnings (criterio 2.10)', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true]);
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        foreach (['2027-01-04', '2027-01-05', '2027-01-06'] as $date) {
            csvMark($this->ana, MarkType::Start, "{$date} 08:00");
            csvMark($this->ana, MarkType::End, "{$date} 17:00");
        }
        csvMark($this->ana, MarkType::Start, '2027-01-07 08:00');
        csvMark($this->ana, MarkType::End, '2027-01-07 16:00');
        OvertimeDecisionFactory::new()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'date' => '2027-01-04', 'minutes' => 60, 'reason' => 'Motivo reservado de RH']);
        OvertimeDecisionFactory::new()->notAuthorized()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'date' => '2027-01-05', 'minutes' => 60, 'reason' => 'Motivo reservado de RH']);
        $this->actingAs($this->hr);

        $content = $this->get(exportUrl(plantWeek($this)))->streamedContent();
        $lines = explode("\n", $content);

        expect($lines[0])->toEndWith(',Revisada el,Autorización de extra')
            ->and($lines[1])->toEndWith(',540,9:00,480,8:00,60,1:00,0,0:00,0,0:00,Fuerte,0,,sin confirmar,,,,,,,Extra autorizado')
            ->and($lines[2])->toEndWith(',sin confirmar,,,,,,,Extra no autorizado')
            ->and($lines[3])->toEndWith(',sin confirmar,,,,,,,Extra por autorizar')
            ->and($lines[4])->toEndWith(',sin confirmar,,,,,,,')
            ->and($content)->not->toContain('Motivo reservado');
    });

    it('sends it as a download nobody keeps, named after the center and the period with safe characters only', function (): void {
        $this->plant->update(['name' => 'Planta "Norte" / Ñuñoa']);
        $this->actingAs($this->hr);

        $response = $this->get(exportUrl(plantWeek($this)))->assertOk();

        expect($response->headers->get('Content-Type'))->toBe('text/csv; charset=UTF-8')
            ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename=registro-jornada-planta-norte-nunoa-2027-01-04-2027-01-10.csv')
            ->and($response->headers->get('Cache-Control'))->toContain('no-store');
    });

    it('gives only the header for a period with no marks', function (): void {
        csvMark($this->ana, MarkType::Start, '2027-01-12 08:00');
        $this->actingAs($this->hr);

        expect($this->get(exportUrl(plantWeek($this)))->assertOk()->streamedContent())->toBe("\u{FEFF}".AUTHORITY_CSV_HEADER."\n");
    });

    it('neutralizes a cell a spreadsheet would run as a formula', function (): void {
        $this->ana->update(['name' => '=HYPERLINK("http://x","y")', 'job_title' => '@SUM(1+1)']);
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => "\tBob", 'job_title' => '-2+3']);
        foreach ([$this->ana, $bob] as $person) {
            $start = csvMark($person, MarkType::Start, '2027-01-05 08:00');
            csvMark($person, MarkType::End, '2027-01-05 16:00');
        }
        AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $bob->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::BreakStart,
            'marked_at' => CarbonImmutable::parse('2027-01-05 12:00', 'America/Mexico_City')->utc(), 'method' => MarkMethod::Correction,
            'corrected_by' => User::factory(), 'reason' => '+cmd|/C calc',
        ]);
        $this->actingAs($this->hr);

        $body = $this->get(exportUrl(plantWeek($this)))->streamedContent();

        // A quote first: the spreadsheet shows the text as it is and runs nothing. A reason is never first in its cell.
        expect($body)->toContain(",AAC010101AB1,,\"'\tBob\",,'-2+3,2027-01-05,")
            ->toContain(",AAC010101AB1,,\"'=HYPERLINK(\"\"http://x\"\",\"\"y\"\")\",,'@SUM(1+1),2027-01-05,")
            ->toContain(',1,"marca agregada (inicio de pausa 12:00, por RH): +cmd|/C calc",')
            ->not->toContain("\n=")->not->toContain(',=')->not->toContain(',@')->not->toContain(',-2');
    });

    it('says «Regresó a trabajar» in the warnings of a day with a return, never what the person wrote (criterio 5.2)', function (): void {
        csvMark($this->ana, MarkType::Start, '2027-01-05 08:00');
        csvMark($this->ana, MarkType::End, '2027-01-05 16:00');
        AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::Start,
            'marked_at' => CarbonImmutable::parse('2027-01-05 19:00', 'America/Mexico_City')->utc(), 'return_reason' => 'Volví a cerrar el inventario.',
        ]);
        csvMark($this->ana, MarkType::End, '2027-01-05 21:00');
        $this->actingAs($this->hr);

        $body = $this->get(exportUrl(plantWeek($this)))->streamedContent();

        expect(explode("\n", $body)[1])->toEndWith(',sin confirmar,,Regresó a trabajar,,,,,')
            ->and($body)->not->toContain('cerrar el inventario');
    });

    it('never carries where a mark was taken nor the device', function (): void {
        $mark = csvMark($this->ana, MarkType::Start, '2027-01-05 08:00');
        csvMark($this->ana, MarkType::End, '2027-01-05 16:00');
        $this->actingAs($this->hr);

        expect($this->get(exportUrl(plantWeek($this)))->streamedContent())->not->toContain('19.43')->not->toContain('99.13')
            ->not->toContain('12.5')->not->toContain('11.25')->not->toContain((string) $mark->credential_id)->not->toContain('lat');
    });
});

describe('who may download it', function (): void {
    it('refuses a viewer', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(exportUrl(plantWeek($this)))->assertForbidden();
    });

    it('answers 404 to a union', function (): void {
        $union = Tenant::factory()->union()->create();
        $this->actingAs(memberOf($union, TenantRole::Owner));

        $this->get(exportUrl(plantWeek($this), $union->slug))->assertNotFound();
    });

    it('answers 404 to a center archived, of another company or unknown', function (): void {
        $archived = WorkCenter::factory()->for($this->tenant)->archived()->create();
        $foreign = WorkCenter::factory()->for(Tenant::factory()->create())->create();
        $this->actingAs($this->hr);

        $this->get(exportUrl(plantWeek($this, ['center' => $archived->id])))->assertNotFound();
        $this->get(exportUrl(plantWeek($this, ['center' => $foreign->id])))->assertNotFound();
        $this->get(exportUrl(plantWeek($this, ['center' => '9b2f6a52-0c4e-4f3b-8a51-6a1f4bdb2c11'])))->assertNotFound();
    });
});

describe('the period', function (): void {
    it('takes up to 366 days', function (): void {
        $this->actingAs($this->hr);

        $this->get(exportUrl(plantWeek($this, ['from' => '2027-01-01', 'to' => '2028-01-01'])))->assertOk();
    });

    it('refuses a longer period, one that ends before it starts, or no dates, in Spanish', function (array $query, array $errors): void {
        $this->actingAs($this->hr);

        // Back to the page the link was on, where the errors show under the fields.
        $this->from('/admin/acme/attendance')->get(exportUrl(plantWeek($this, $query)))
            ->assertRedirect('/admin/acme/attendance')
            ->assertSessionHasErrors($errors);
    })->with([
        '367 days' => [['from' => '2027-01-01', 'to' => '2028-01-02'], ['to' => 'El periodo puede ser de hasta 366 días.']],
        'the end before the start' => [['from' => '2027-01-10', 'to' => '2027-01-04'], ['to' => 'La fecha final no puede ser anterior a la inicial.']],
        'no dates' => [['from' => '', 'to' => ''], ['from' => 'El campo fecha inicial es obligatorio.', 'to' => 'El campo fecha final es obligatorio.']],
        'not a date' => [['from' => '2027-02-30'], ['from' => 'Escribe una fecha inicial válida.']],
        'no center' => [['center' => ''], ['center' => 'Elige un centro de trabajo.']],
    ]);
});

it('takes the longest period it exports from config/attendance.php (366 days by default)', function (): void {
    expect(config('attendance.report.export_max_days'))->toBe(366);
    config(['attendance.report.export_max_days' => 7]);
    $this->actingAs($this->hr);

    $this->get(route('tenant.attendance.report.export', ['acme', 'center' => $this->plant->id, 'from' => '2027-01-25', 'to' => '2027-01-31']))->assertOk()->streamedContent();
    $this->get(route('tenant.attendance.report.export', ['acme', 'center' => $this->plant->id, 'from' => '2027-01-24', 'to' => '2027-01-31']))
        ->assertSessionHasErrors(['to' => 'El periodo puede ser de hasta 7 días.']);
});
