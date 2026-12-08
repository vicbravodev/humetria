<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Support\ReturnToWork;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;

mutates(ReturnToWork::class);

/*
 * «Regresé a trabajar» (criterio 5.2, v0.17): a new start after a day closed with its end is a return when it falls on the
 * same working day, or less than 8 h after the end and not within ±4 h of the start time of another day's shift.
 */

const RETURN_ZONE = 'America/Mexico_City';

function returnAt(string $local): CarbonImmutable
{
    return CarbonImmutable::parse($local, RETURN_ZONE)->utc();
}

/**
 * A schedule whose every day starts at `$start` (minutes from midnight), but the weekdays in `$rest`.
 *
 * @param  list<int>  $rest
 */
function returnSchedule(int $start, array $rest = []): AttendanceSchedule
{
    $days = range(1, 7);

    return AttendanceSchedule::factory()->make([
        'minutes_by_weekday' => array_combine($days, array_map(fn (int $day): int => in_array($day, $rest, true) ? 0 : 480, $days)),
        'starts_by_weekday' => array_combine($days, array_fill(0, 7, $start)),
    ]);
}

// Monday 9 November 2026 is «lun».
dataset('returns', [
    'the table: 9:00, back the same evening' => [540, '2026-11-09 09:00', '2026-11-09 18:00', '2026-11-09 20:00', true],
    'the table: 9:00, back the next morning' => [540, '2026-11-09 09:00', '2026-11-09 18:00', '2026-11-10 09:00', false],
    'the table: 22:00, back an hour after the night' => [1320, '2026-11-09 22:00', '2026-11-10 06:00', '2026-11-10 07:00', true],
    'the table: 22:00, back for the next night' => [1320, '2026-11-09 22:00', '2026-11-10 06:00', '2026-11-10 22:00', false],
    'the table: no time, started before midnight' => [null, '2026-11-09 23:00', '2026-11-10 08:00', '2026-11-10 22:00', false],
    'the table: no time, started after midnight' => [null, '2026-11-10 00:30', '2026-11-10 08:00', '2026-11-10 22:00', true],
    'another date, 7:59 after the end' => [null, '2026-11-09 16:00', '2026-11-09 23:00', '2026-11-10 06:59', true],
    'another date, 8:00 after the end' => [null, '2026-11-09 16:00', '2026-11-09 23:00', '2026-11-10 07:00', false],
    '4:01 before the next shift' => [540, '2026-11-09 23:00', '2026-11-10 02:00', '2026-11-10 04:59', true],
    'exactly 4:00 before the next shift' => [540, '2026-11-09 23:00', '2026-11-10 02:00', '2026-11-10 05:00', false],
    'exactly 4:00 after the next shift started' => [540, '2026-11-09 20:00', '2026-11-10 06:00', '2026-11-10 13:00', false],
    '4:01 after the next shift started' => [540, '2026-11-09 20:00', '2026-11-10 06:00', '2026-11-10 13:01', true],
]);

it('tells a return from a new day', function (?int $start, string $closedStart, string $closedEnd, string $back, bool $return): void {
    expect(ReturnToWork::is(returnAt($back), returnAt($closedStart), returnAt($closedEnd), $start === null ? null : returnSchedule($start), RETURN_ZONE))->toBe($return);
})->with('returns');

it('has no shift start on a rest day', function (): void {
    $back = returnAt('2026-11-10 05:00');

    expect(ReturnToWork::is($back, returnAt('2026-11-09 20:00'), returnAt('2026-11-10 03:00'), returnSchedule(540), RETURN_ZONE))->toBeFalse()
        ->and(ReturnToWork::is($back, returnAt('2026-11-09 20:00'), returnAt('2026-11-10 03:00'), returnSchedule(540, rest: [2]), RETURN_ZONE))->toBeTrue();
});

it('reads the day in the zone it is given', function (): void {
    // 18:30 in Mexico City is the same Monday there, and 01:30 of Tuesday in Madrid, 8:30 after the end.
    expect(ReturnToWork::is(returnAt('2026-11-09 18:30'), returnAt('2026-11-09 09:00'), returnAt('2026-11-09 10:00'), null, RETURN_ZONE))->toBeTrue()
        ->and(ReturnToWork::is(returnAt('2026-11-09 18:30'), returnAt('2026-11-09 09:00'), returnAt('2026-11-09 10:00'), null, 'Europe/Madrid'))->toBeFalse();
});

describe('applies', function (): void {
    beforeEach(function (): void {
        $this->tenant = Tenant::factory()->create();
        $this->center = WorkCenter::factory()->for($this->tenant)->create();
        $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
        workIn($this->tenant);
    });

    function anaMarked(MarkType $type, string $local): AttendanceMark
    {
        return AttendanceMark::factory()->create([
            'tenant_id' => test()->tenant->id, 'work_center_id' => test()->center->id, 'employee_id' => test()->ana->id,
            'type' => $type, 'marked_at' => returnAt($local),
        ]);
    }

    it('is false with no marks, and with the day still open', function (): void {
        expect(ReturnToWork::applies($this->ana->id, returnAt('2026-11-09 20:00'), RETURN_ZONE))->toBeFalse();

        anaMarked(MarkType::Start, '2026-11-09 09:00');

        expect(ReturnToWork::applies($this->ana->id, returnAt('2026-11-09 20:00'), RETURN_ZONE))->toBeFalse();
    });

    it('is true after a day closed the same date', function (): void {
        anaMarked(MarkType::Start, '2026-11-09 09:00');
        anaMarked(MarkType::BreakStart, '2026-11-09 13:00');
        anaMarked(MarkType::BreakEnd, '2026-11-09 13:30');
        anaMarked(MarkType::End, '2026-11-09 18:00');

        expect(ReturnToWork::applies($this->ana->id, returnAt('2026-11-09 20:00'), RETURN_ZONE))->toBeTrue()
            ->and(ReturnToWork::applies($this->ana->id, returnAt('2026-11-10 09:00'), RETURN_ZONE))->toBeFalse();
    });

    it('is false after a forgotten end, which is no closed day', function (): void {
        anaMarked(MarkType::Start, '2026-11-09 01:00');
        anaMarked(MarkType::End, '2026-11-09 02:00');
        $forgotten = returnAt('2026-11-09 20:00');

        expect(ReturnToWork::applies($this->ana->id, $forgotten, RETURN_ZONE))->toBeTrue();

        anaMarked(MarkType::Start, '2026-11-09 03:00');

        expect(ReturnToWork::applies($this->ana->id, $forgotten, RETURN_ZONE))->toBeFalse();
    });

    it('reads the start of the closed day, not an earlier one', function (): void {
        anaMarked(MarkType::Start, '2026-11-08 09:00');
        anaMarked(MarkType::End, '2026-11-08 17:00');
        anaMarked(MarkType::Start, '2026-11-09 09:00');
        anaMarked(MarkType::End, '2026-11-09 10:00');

        // 21:00 is 11 h after the end: only the same working day (Monday's start) makes it a return.
        expect(ReturnToWork::applies($this->ana->id, returnAt('2026-11-09 21:00'), RETURN_ZONE))->toBeTrue();
    });

    it('reads the marks in effect: a voided end leaves the day open', function (): void {
        anaMarked(MarkType::Start, '2026-11-09 09:00');
        $end = anaMarked(MarkType::End, '2026-11-09 18:00');
        AttendanceMark::factory()->correcting($end)->create(['marked_at' => null]);

        expect(ReturnToWork::applies($this->ana->id, returnAt('2026-11-09 20:00'), RETURN_ZONE))->toBeFalse();
    });

    it('reads the person\'s schedule of that day', function (): void {
        anaMarked(MarkType::Start, '2026-11-09 23:00');
        anaMarked(MarkType::End, '2026-11-10 02:00');
        $back = returnAt('2026-11-10 05:00');

        expect(ReturnToWork::applies($this->ana->id, $back, RETURN_ZONE))->toBeTrue();

        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'starts_by_weekday' => array_fill_keys(range(1, 7), 540)]);

        expect(ReturnToWork::applies($this->ana->id, $back, RETURN_ZONE))->toBeFalse();
    });

    it('is only of the person asked about', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
        anaMarked(MarkType::Start, '2026-11-09 09:00');
        anaMarked(MarkType::End, '2026-11-09 18:00');

        expect(ReturnToWork::applies($bob->id, returnAt('2026-11-09 20:00'), RETURN_ZONE))->toBeFalse();
    });
});

describe('among', function (): void {
    /** A mark of one person made (not kept) at `$local`. */
    function returnMark(MarkType $type, ?string $local, string $id): AttendanceMark
    {
        return AttendanceMark::factory()->make(['id' => $id, 'employee_id' => 'ana', 'type' => $type, 'marked_at' => $local === null ? null : returnAt($local), 'timezone' => RETURN_ZONE]);
    }

    it('tells each start right after a day closed with its end, by the start of that day', function (): void {
        $marks = [
            returnMark(MarkType::Start, '2026-11-09 09:00', 'a'),
            returnMark(MarkType::End, '2026-11-09 18:00', 'b'),
            returnMark(MarkType::Start, '2026-11-09 20:00', 'c'),
            returnMark(MarkType::BreakStart, '2026-11-09 21:00', 'd'),
            returnMark(MarkType::End, '2026-11-09 22:00', 'e'),
            returnMark(MarkType::Start, '2026-11-10 09:00', 'f'),
            returnMark(MarkType::End, '2026-11-10 10:00', 'g'),
            returnMark(MarkType::Start, '2026-11-10 21:00', 'h'),
        ];

        // h is 11 h after g, but on the date of the day that began at f.
        expect(ReturnToWork::among($marks, null))->toBe(['c' => true, 'h' => true]);
    });

    it('tells no return without the start of the closed day, after a mark that is no end, nor of a start with no time', function (): void {
        expect(ReturnToWork::among([returnMark(MarkType::End, '2026-11-09 18:00', 'a'), returnMark(MarkType::Start, '2026-11-09 20:00', 'b')], null))->toBe([])
            ->and(ReturnToWork::among([returnMark(MarkType::Start, '2026-11-09 09:00', 'a'), returnMark(MarkType::BreakEnd, '2026-11-09 18:00', 'b'), returnMark(MarkType::Start, '2026-11-09 20:00', 'c')], null))->toBe([])
            ->and(ReturnToWork::among([returnMark(MarkType::Start, '2026-11-09 09:00', 'a'), returnMark(MarkType::End, '2026-11-09 18:00', 'b'), returnMark(MarkType::Start, null, 'c')], null))->toBe([]);
    });
});

describe('reasons', function (): void {
    beforeEach(function (): void {
        $this->tenant = Tenant::factory()->create();
        $this->center = WorkCenter::factory()->for($this->tenant)->create();
        $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
        workIn($this->tenant);
    });

    function anaStart(string $local, ?string $reason = null): AttendanceMark
    {
        return AttendanceMark::factory()->create([
            'tenant_id' => test()->tenant->id, 'work_center_id' => test()->center->id, 'employee_id' => test()->ana->id,
            'type' => MarkType::Start, 'marked_at' => returnAt($local), 'return_reason' => $reason,
        ]);
    }

    it('reads the reason of each return from itself, and of a corrected one from the mark the person made, down its chain', function (): void {
        $own = anaStart('2026-11-09 20:00', 'Volví a cerrar el inventario.');
        $original = anaStart('2026-11-10 20:00', 'Llegó un pedido urgente.');
        $once = AttendanceMark::factory()->correcting($original)->create(['marked_at' => returnAt('2026-11-10 20:10')]);
        $twice = AttendanceMark::factory()->correcting($once)->create(['marked_at' => returnAt('2026-11-10 20:20')]);

        expect(ReturnToWork::reasons([$own, $twice]))->toBe([$own->id => 'Volví a cerrar el inventario.', $twice->id => 'Llegó un pedido urgente.']);
    });

    it('leaves out a return with no reason written, and a correction whose chain has none', function (): void {
        $tablet = anaStart('2026-11-09 20:00');
        $corrected = AttendanceMark::factory()->correcting(anaStart('2026-11-10 20:00'))->create(['marked_at' => returnAt('2026-11-10 20:10')]);

        expect(ReturnToWork::reasons([$tablet, $corrected]))->toBe([])
            ->and(ReturnToWork::reasons([]))->toBe([]);
    });
});
