<?php

declare(strict_types=1);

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

/** The summary of Asistencia that Humi reads, with the company's standing as `$setup` says. */
function attendanceSummaryOf(AttendanceSetup $setup, object $test): string
{
    app()->instance(AttendanceStanding::class, new readonly class($setup) implements AttendanceStanding
    {
        public function __construct(private AttendanceSetup $setup) {}

        public function current(): AttendanceSetup
        {
            return $this->setup;
        }
    });

    return resolve(AttendanceReader::class)->status(assistantScopeIn($test->a))->summary;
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
