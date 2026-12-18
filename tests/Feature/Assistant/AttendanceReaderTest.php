<?php

declare(strict_types=1);

use App\Modules\Assistant\Data\ComplianceStatus;
use App\Modules\Assistant\Support\PanelLinks;
use App\Modules\Assistant\Support\Readers\AttendanceReader;
use App\Modules\Attendance\Contracts\AttendanceStanding;
use App\Modules\Attendance\Data\AttendanceSetup;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;

mutates(AttendanceReader::class);

/*
 * Humi tells the returns to work of this week by their count only (criterio 5.2): never whose, when, nor what the person wrote.
 */
beforeEach(function (): void {
    // Wednesday 11 November 2026: Monday 9 is this week.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->a = Tenant::factory()->create();
    $this->b = Tenant::factory()->create();
});

/** The status of Asistencia that Humi reads, with the company's standing as `$setup` says. */
function attendanceStatusOf(AttendanceSetup $setup, object $test): ComplianceStatus
{
    app()->instance(AttendanceStanding::class, new readonly class($setup) implements AttendanceStanding
    {
        public function __construct(private AttendanceSetup $setup) {}

        public function current(): AttendanceSetup
        {
            return $this->setup;
        }
    });

    return resolve(AttendanceReader::class)->status(assistantScopeIn($test->a));
}

/** The summary of Asistencia that Humi reads, with the company's standing as `$setup` says. */
function attendanceSummaryOf(AttendanceSetup $setup, object $test): string
{
    return attendanceStatusOf($setup, $test)->summary;
}

/** Ana's Monday closed at 16:00, and back from 19:00 to 21:00 with what she wrote. */
function returnedOnMonday(Tenant $tenant): Employee
{
    $ana = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ana López', 'work_center_id' => WorkCenter::factory()->for($tenant)->create()->id]);
    foreach ([[MarkType::Start, '08:00', null], [MarkType::End, '16:00', null], [MarkType::Start, '19:00', 'Volví a cerrar el inventario.'], [MarkType::End, '21:00', null]] as [$type, $time, $reason]) {
        AttendanceMark::factory()->create([
            'tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id, 'type' => $type,
            'marked_at' => CarbonImmutable::parse("2026-11-09 {$time}", 'America/Mexico_City')->utc(), 'return_reason' => $reason,
        ]);
    }

    return $ana;
}

it('tells how many returns to work there were this week, one or several', function (int $count, string $sentence): void {
    expect(attendanceSummaryOf(new AttendanceSetup(true, 0, 0, returnsThisWeek: $count), $this))->toContain($sentence);
})->with([
    'one' => [1, 'Esta semana hubo 1 regreso a trabajar después de marcar la salida.'],
    'several' => [3, 'Esta semana hubo 3 regresos a trabajar después de marcar la salida.'],
]);

it('says nothing of returns to work when there were none', function (): void {
    expect(attendanceSummaryOf(new AttendanceSetup(true, 0, 0), $this))->not->toContain('regreso');
});

it('tells the company its own returns by their count only, never whose, when nor why, and nothing to another company', function (): void {
    returnedOnMonday($this->a);
    returnedOnMonday($this->b);
    $line = resolve(AttendanceReader::class)->status(assistantScopeIn($this->a))->toArray();

    expect($line['summary'])->toContain('Esta semana hubo 1 regreso a trabajar después de marcar la salida.')
        ->and(json_encode($line))->not->toContain('cerrar el inventario')->not->toContain('Ana')->not->toContain('19:00');
});

it('leaves attendance pending while people lack the CURP the record for the authority asks, first, with its date, never who (Cuarta III)', function (int $count, ?string $due, ?int $daysLeft, string $sentence): void {
    $setup = new AttendanceSetup(true, 2, 0, withoutCurp: $count, curpDue: $due, curpDaysLeft: $daysLeft);
    $status = attendanceStatusOf($setup, $this);

    expect($status->summary)->toStartWith($sentence.' 2 personas no tienen horario.')
        ->and($status->state)->toBe('pending')
        ->and($status->stateLabel)->toBe('Pendiente')
        ->and($status->link)->toBe(resolve(PanelLinks::class)->attendanceSetup());
})->with([
    'several, with its date' => [62, '2027-05-01', 136, '62 personas no tienen CURP registrada: el registro de la jornada que entregas a la autoridad la pide desde el 1 de mayo de 2027 (quedan 136 días).'],
    'one, a day before' => [1, '2030-01-01', 1, '1 persona no tiene CURP registrada: el registro de la jornada que entregas a la autoridad la pide desde el 1 de enero de 2030 (queda 1 día).'],
    'once the day came' => [3, '2027-05-01', 0, '3 personas no tienen CURP registrada: el registro de la jornada que entregas a la autoridad la pide desde el 1 de mayo de 2027.'],
    'a company with no date' => [2, null, null, '2 personas no tienen CURP registrada: el registro de la jornada que entregas a la autoridad la pide.'],
]);

it('tells everyone has a CURP, and puts attendance up to date', function (): void {
    $status = attendanceStatusOf(new AttendanceSetup(true, 0, 0, curpDue: '2027-05-01'), $this);

    expect($status->summary)->toContain('todas las personas tienen horario y CURP')->not->toContain('falta la CURP')
        ->and($status->state)->toBe('up_to_date');
});
