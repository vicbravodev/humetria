<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\LunchRule;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Support\WorkedDay;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

mutates(WorkedDay::class);

/**
 * @param  list<array{MarkType, string}>  $marks
 * @return list<AttendanceMark>
 */
function dayOfMarks(array $marks, string $timezone = 'America/Mexico_City', ?string $awayCenterId = null): array
{
    return array_map(fn (array $mark): AttendanceMark => new AttendanceMark(['type' => $mark[0], 'marked_at' => CarbonImmutable::parse($mark[1], 'UTC'), 'timezone' => $timezone, 'away_center_id' => $awayCenterId]), $marks);
}

it('counts the minutes of a day with marks made without a connection as those of any other', function (MarkMethod $method): void {
    $day = [
        new AttendanceMark(['type' => MarkType::Start, 'marked_at' => CarbonImmutable::parse('2027-01-05 14:00', 'UTC'), 'timezone' => 'America/Mexico_City', 'method' => $method]),
        new AttendanceMark(['type' => MarkType::End, 'marked_at' => CarbonImmutable::parse('2027-01-05 22:30', 'UTC'), 'timezone' => 'America/Mexico_City', 'method' => $method]),
    ];

    expect(WorkedDay::hours(CarbonImmutable::parse('2027-01-05'), $day, null)->workedMinutes)->toBe(510);
})->with([MarkMethod::OfflineQr, MarkMethod::OfflineDeclared]);

it('counts the breaks of a day, a break the day ended in included', function (array $marks, int $breaks, int $worked): void {
    $day = dayOfMarks($marks);

    expect(WorkedDay::breakMinutes($day))->toBe($breaks)
        ->and(WorkedDay::hours(CarbonImmutable::parse('2027-01-05'), $day, null)->workedMinutes)->toBe($worked);
})->with([
    'none' => [[[MarkType::Start, '2027-01-05 08:00'], [MarkType::End, '2027-01-05 16:00']], 0, 480],
    'two' => [[
        [MarkType::Start, '2027-01-05 08:00'], [MarkType::BreakStart, '2027-01-05 10:00'], [MarkType::BreakEnd, '2027-01-05 10:15'],
        [MarkType::BreakStart, '2027-01-05 13:00'], [MarkType::BreakEnd, '2027-01-05 13:59:59'], [MarkType::End, '2027-01-05 17:00'],
    ], 74, 465],
    'ended during one' => [[[MarkType::Start, '2027-01-05 08:00'], [MarkType::BreakStart, '2027-01-05 15:00'], [MarkType::End, '2027-01-05 15:30']], 30, 420],
    'still on one' => [[[MarkType::Start, '2027-01-05 08:00'], [MarkType::BreakStart, '2027-01-05 15:00']], 0, 420],
]);

it('counts as worked the part of the breaks the lunch rule of the schedule says, and none with no rule', function (?LunchRule $rule, int $worked): void {
    // 08:00 to 17:00 with an hour and a quarter of breaks: 465 between marks.
    $day = dayOfMarks([
        [MarkType::Start, '2027-01-05 08:00'], [MarkType::BreakStart, '2027-01-05 10:00'], [MarkType::BreakEnd, '2027-01-05 10:15'],
        [MarkType::BreakStart, '2027-01-05 13:00'], [MarkType::BreakEnd, '2027-01-05 14:00'], [MarkType::End, '2027-01-05 17:00'],
    ]);
    $schedule = new AttendanceSchedule(['minutes_by_weekday' => [2 => 480], 'lunch_minutes' => $rule === null ? null : 75, 'lunch_rule' => $rule]);

    expect(WorkedDay::hours(CarbonImmutable::parse('2027-01-05'), $day, $schedule)->workedMinutes)->toBe($worked);
})->with([
    'continuous: the half hour (art. 63)' => [LunchRule::Continuous, 495],
    'cannot leave: all of them (art. 64)' => [LunchRule::OnSite, 540],
    'discontinuous: none' => [LunchRule::Discontinuous, 465],
    'no rule, as before' => [null, 465],
]);

it('counts in a continuous day only the breaks taken, up to the half hour, and nothing of a break still going', function (): void {
    $schedule = new AttendanceSchedule(['minutes_by_weekday' => [2 => 480], 'lunch_minutes' => 60, 'lunch_rule' => LunchRule::Continuous]);
    $short = dayOfMarks([[MarkType::Start, '2027-01-05 08:00'], [MarkType::BreakStart, '2027-01-05 12:00'], [MarkType::BreakEnd, '2027-01-05 12:20'], [MarkType::End, '2027-01-05 16:20']]);
    $going = dayOfMarks([[MarkType::Start, '2027-01-05 08:00'], [MarkType::BreakStart, '2027-01-05 12:00']]);

    expect(WorkedDay::hours(CarbonImmutable::parse('2027-01-05'), $short, $schedule)->workedMinutes)->toBe(500)
        ->and(WorkedDay::hours(CarbonImmutable::parse('2027-01-05'), $going, $schedule)->workedMinutes)->toBe(240);
});

it('counts nothing of a stretch whose end was forgotten, even when a new start comes the same day, and says it misses its end', function (): void {
    // Opened at 00:30, forgotten, and a new start at 17:00 of the same date (criterio 5.2, «Salida olvidada»).
    $day = dayOfMarks([
        [MarkType::Start, '2027-01-05 00:30'], [MarkType::BreakStart, '2027-01-05 04:00'], [MarkType::Start, '2027-01-05 17:00'], [MarkType::End, '2027-01-05 18:00'],
    ]);

    expect(WorkedDay::hours(CarbonImmutable::parse('2027-01-05'), $day, null)->workedMinutes)->toBe(270)
        ->and(WorkedDay::breakMinutes($day))->toBe(0)
        ->and(WorkedDay::missingEnd($day))->toBeTrue()
        ->and(WorkedDay::missingEnd(dayOfMarks([[MarkType::Start, '2027-01-05 08:00'], [MarkType::End, '2027-01-05 16:00'], [MarkType::Start, '2027-01-05 17:00'], [MarkType::End, '2027-01-05 18:00']])))->toBeFalse();
});

/** A schedule that starts at 09:00 (540) on Tuesday the 5th, and rests on Wednesday the 6th. */
function lateSchedule(?int $start = 540): AttendanceSchedule
{
    return (new AttendanceSchedule)->forceFill([
        'minutes_by_weekday' => [1 => 480, 2 => 480, 3 => 0, 4 => 480, 5 => 480, 6 => 0, 7 => 0],
        'starts_by_weekday' => $start === null ? null : [1 => $start, 2 => $start, 3 => $start, 4 => $start, 5 => $start, 6 => null, 7 => null],
    ]);
}

/** The lateness of a day whose first mark is a start at `$at` (Mexico City time), against 09:00 and a 10-minute tolerance unless told otherwise. */
function lateness(string $at, ?AttendanceSchedule $schedule = null, string $date = '2027-01-05', int $tolerance = 10, bool $away = false): ?int
{
    $utc = CarbonImmutable::parse($at, 'America/Mexico_City')->utc()->format('Y-m-d H:i');
    $marks = $at === '' ? [] : dayOfMarks([[MarkType::Start, $utc]]);

    return WorkedDay::hours(CarbonImmutable::parse($date, 'America/Mexico_City'), $marks, $schedule ?? lateSchedule(), $tolerance, $away)->lateMinutes;
}

describe('the lateness of a day (informational: it never changes the hours)', function (): void {
    it('is 0 when the first start is early, on time or at the last minute of the tolerance, and counts from the start after it', function (string $at, int $late): void {
        expect(lateness($at))->toBe($late);
    })->with([
        'early' => ['2027-01-05 08:50', 0],
        'on time' => ['2027-01-05 09:00', 0],
        'at the tolerance' => ['2027-01-05 09:10', 0],
        'a minute past it' => ['2027-01-05 09:11', 11],
        'an hour and a half' => ['2027-01-05 10:30', 90],
    ]);

    it('is exact with no tolerance', function (): void {
        expect(lateness('2027-01-05 09:01', tolerance: 0))->toBe(1)->and(lateness('2027-01-05 09:00', tolerance: 0))->toBe(0);
    });

    it('is null with no start time, no mark, a rest day, an approved absence or no schedule', function (): void {
        expect(lateness('2027-01-05 10:00', lateSchedule(null)))->toBeNull()
            ->and(lateness('2027-01-05 10:00', (new AttendanceSchedule)->forceFill(['minutes_by_weekday' => [2 => 480], 'starts_by_weekday' => [2 => null]])))->toBeNull()
            ->and(lateness('', date: '2027-01-05'))->toBeNull()
            ->and(lateness('2027-01-06 10:00', date: '2027-01-06'))->toBeNull()
            ->and(lateness('2027-01-05 10:00', away: true))->toBeNull()
            ->and(WorkedDay::hours(CarbonImmutable::parse('2027-01-05'), dayOfMarks([[MarkType::Start, '2027-01-05 16:00']]), null, 10)->lateMinutes)->toBeNull();
    });

    it('measures the first start of the day, not the one after a break', function (): void {
        $marks = dayOfMarks([[MarkType::Start, '2027-01-05 15:20'], [MarkType::BreakStart, '2027-01-05 18:00'], [MarkType::BreakEnd, '2027-01-05 19:00']]);

        expect(WorkedDay::hours(CarbonImmutable::parse('2027-01-05', 'America/Mexico_City'), $marks, lateSchedule(), 10)->lateMinutes)->toBe(20);
    });

    it('is null for a day whose marks hold no start', function (): void {
        $marks = dayOfMarks([[MarkType::End, '2027-01-05 23:00']]);

        expect(WorkedDay::hours(CarbonImmutable::parse('2027-01-05', 'America/Mexico_City'), $marks, lateSchedule(), 10)->lateMinutes)->toBeNull();
    });

    it('counts a night shift that starts at 22:00 and marks at 00:05 as 125 minutes late, on the day the shift began', function (): void {
        // Starts at 22:00 Tuesday the 5th; marks at 00:05 of the 6th (06:05 UTC).
        $marks = dayOfMarks([[MarkType::Start, '2027-01-06 06:05']]);

        expect(WorkedDay::hours(CarbonImmutable::parse('2027-01-05', 'America/Mexico_City'), $marks, lateSchedule(22 * 60), 10)->lateMinutes)->toBe(125);
    });

    it('leaves the worked and scheduled minutes as they were', function (): void {
        $marks = dayOfMarks([[MarkType::Start, '2027-01-05 15:30'], [MarkType::End, '2027-01-05 23:30']]);
        $date = CarbonImmutable::parse('2027-01-05', 'America/Mexico_City');
        $with = WorkedDay::hours($date, $marks, lateSchedule(), 10);
        $without = WorkedDay::hours($date, $marks, lateSchedule(null), 10);

        expect($with->lateMinutes)->toBe(30)
            ->and([$with->workedMinutes, $with->scheduledMinutes, $with->restDay])->toBe([$without->workedMinutes, $without->scheduledMinutes, $without->restDay])
            ->and($with->workedMinutes)->toBe(480);
    });
});

describe('in the zone of each work center (design of time zones, §5)', function (): void {
    /** A schedule that starts every weekday at 06:00. */
    function sixAm(): AttendanceSchedule
    {
        return (new AttendanceSchedule)->forceFill([
            'minutes_by_weekday' => [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 480, 7 => 480],
            'starts_by_weekday' => [1 => 360, 2 => 360, 3 => 360, 4 => 360, 5 => 360, 6 => 360, 7 => 360],
        ]);
    }

    it('is 0 for a start at the shift\'s time in every zone', function (string $zone): void {
        $at = CarbonImmutable::parse('2027-01-05 06:00', $zone)->utc()->format('Y-m-d H:i');

        expect(WorkedDay::hours(CarbonImmutable::parse('2027-01-05', $zone), dayOfMarks([[MarkType::Start, $at]], $zone), sixAm())->lateMinutes)->toBe(0);
    })->with(['America/Cancun', 'America/Monterrey', 'America/Mexico_City', 'America/Hermosillo', 'America/Tijuana']);

    it('is the same hour late in Tijuana in summer and in winter', function (string $date): void {
        $at = CarbonImmutable::parse("{$date} 07:00", 'America/Tijuana')->utc()->format('Y-m-d H:i');

        expect(WorkedDay::hours(CarbonImmutable::parse($date, 'America/Tijuana'), dayOfMarks([[MarkType::Start, $at]], 'America/Tijuana'), sixAm())->lateMinutes)->toBe(60);
    })->with(['summer' => ['2026-07-01'], 'winter' => ['2026-12-01']]);

    it('reads the shift in the zone the start was taken, so a center that changed zone keeps its old days', function (): void {
        // Taken in Tijuana at 06:00; the week is read today in Hermosillo, where that instant was 07:00.
        $at = CarbonImmutable::parse('2027-01-05 06:00', 'America/Tijuana')->utc()->format('Y-m-d H:i');

        expect(WorkedDay::hours(CarbonImmutable::parse('2027-01-05', 'America/Hermosillo'), dayOfMarks([[MarkType::Start, $at]], 'America/Tijuana'), sixAm())->lateMinutes)->toBe(0);
    });

    it('measures no lateness of a day started at another center of the company, and still counts its hours', function (): void {
        // From Monterrey, marking in Tijuana at 06:00 there: two hours after 06:00 of Monterrey, and not a lateness.
        $marks = dayOfMarks([[MarkType::Start, '2027-01-05 14:00'], [MarkType::End, '2027-01-05 22:00']], 'America/Tijuana', 'a-center-away');
        $day = WorkedDay::hours(CarbonImmutable::parse('2027-01-05', 'America/Monterrey'), $marks, sixAm());

        expect($day->lateMinutes)->toBeNull()->and($day->workedMinutes)->toBe(480);
    });

    describe('on a visit to a center enabled for the person (criterio 2.6, decisión del dueño 2026-12-02)', function (): void {
        /**
         * A day of someone based in Mexico City whose marks are `[type, local time of Tijuana, visited?]`: a visit keeps the base's
         * zone (its days are the base's) and names the center it was taken at.
         *
         * @param  list<array{MarkType, string, bool}>  $marks
         * @return list<AttendanceMark>
         */
        function visitDay(array $marks, MarkMethod $method = MarkMethod::QrAndGeofence): array
        {
            return array_map(fn (array $mark): AttendanceMark => new AttendanceMark([
                'type' => $mark[0], 'marked_at' => CarbonImmutable::parse($mark[1], 'America/Tijuana')->utc(), 'timezone' => 'America/Mexico_City',
                'visit_center_id' => $mark[2] ? 'tijuana' : null, 'method' => $method,
            ]), $marks);
        }

        /**
         * The lateness of that day against 09:00 and a 10-minute tolerance, knowing the visited center is in `$zone`.
         *
         * @param  list<AttendanceMark>  $marks
         */
        function visitLateness(array $marks, string $date = '2027-01-05', string $zone = 'America/Tijuana', ?AttendanceSchedule $schedule = null): ?int
        {
            return WorkedDay::hours(CarbonImmutable::parse($date), $marks, $schedule ?? lateSchedule(), 10, false, ['tijuana' => $zone])->lateMinutes;
        }

        it('measures the start with the clock of the visited center, in winter and in summer, and with the base\'s when the start was there', function (string $date, int $baseLate): void {
            // Punctual by Tijuana's clock: 09:00 there is 11:00 in Mexico City in winter and 10:00 in summer.
            expect(visitLateness(visitDay([[MarkType::Start, "{$date} 09:00", true], [MarkType::End, "{$date} 17:00", true]]), $date))->toBe(0)
                ->and(visitLateness(visitDay([[MarkType::Start, "{$date} 09:25", true]]), $date))->toBe(25)
                // Started at the base and ended at the visit: the start is the base's, at the base's clock.
                ->and(visitLateness(visitDay([[MarkType::Start, "{$date} 09:00", false], [MarkType::End, "{$date} 17:00", true]]), $date))->toBe($baseLate);
        })->with([
            'winter, two hours apart' => ['2027-01-05', 120],
            // Tijuana moved its clock on Sunday 14 March 2027 and Mexico City did not: one hour apart from that Monday.
            'the day after the change of time on the border' => ['2027-03-15', 60],
            'summer, one hour apart' => ['2027-07-06', 60],
        ]);

        it('reads the first start of the day: a later start at the visit does not move it', function (): void {
            $marks = visitDay([[MarkType::Start, '2027-01-05 07:00', false], [MarkType::End, '2027-01-05 08:00', false], [MarkType::Start, '2027-01-05 12:00', true]]);

            expect(visitLateness($marks))->toBe(0);
        });

        it('is the same as at the base when the visited center shares its zone', function (): void {
            expect(visitLateness(visitDay([[MarkType::Start, '2027-01-05 09:00', true]]), zone: 'America/Mexico_City'))->toBe(120)
                ->and(visitLateness(visitDay([[MarkType::Start, '2027-01-05 07:00', true]]), zone: 'America/Mexico_City'))->toBe(0);
        });

        it('counts a start made without a connection at a visit as any other, at its counted hour', function (MarkMethod $method): void {
            expect(visitLateness(visitDay([[MarkType::Start, '2027-01-05 09:30', true]], $method)))->toBe(30);
        })->with([MarkMethod::OfflineQr, MarkMethod::OfflineDeclared]);

        it('reads a night shift on a visit on the night it began, by the visited clock', function (): void {
            // 22:00 of Tijuana on Tuesday the 5th is 00:00 of Wednesday in Mexico City: still Tuesday's shift, on time.
            expect(visitLateness(visitDay([[MarkType::Start, '2027-01-05 22:00', true]]), schedule: lateSchedule(22 * 60)))->toBe(0)
                ->and(visitLateness(visitDay([[MarkType::Start, '2027-01-05 22:40', true]]), schedule: lateSchedule(22 * 60)))->toBe(40);
        });

        it('leaves a start at a center not enabled for the person with no lateness, and the hours as they were', function (): void {
            $marks = dayOfMarks([[MarkType::Start, '2027-01-05 17:00'], [MarkType::End, '2027-01-05 23:00']], 'America/Tijuana', 'tijuana');
            $day = WorkedDay::hours(CarbonImmutable::parse('2027-01-05'), $marks, lateSchedule(), 10, false, ['tijuana' => 'America/Tijuana']);

            expect($day->lateMinutes)->toBeNull()->and($day->workedMinutes)->toBe(360);
        });

        it('tells the start agreed at the visited center at the base\'s clock, for la línea del día, in winter and in summer', function (string $date, int $at): void {
            // 09:00 of Tijuana is 11:00 in Mexico City in winter and 10:00 in summer.
            expect(WorkedDay::visitStart(CarbonImmutable::parse($date), visitDay([[MarkType::Start, "{$date} 09:00", true]]), 540, ['tijuana' => 'America/Tijuana']))->toBe($at);
        })->with([
            'winter' => ['2027-01-05', 660],
            'summer' => ['2027-07-06', 600],
        ]);

        it('tells a night start agreed at the visit that falls on the base\'s next day past midnight', function (): void {
            // 22:30 of Tijuana on the 5th is 00:30 of the 6th in Mexico City.
            expect(WorkedDay::visitStart(CarbonImmutable::parse('2027-01-05'), visitDay([[MarkType::Start, '2027-01-05 22:30', true]]), 22 * 60 + 30, ['tijuana' => 'America/Tijuana']))->toBe(24 * 60 + 30);
        });

        it('tells no start at the visit when nothing moves: no visit, no start agreed, a center on the base\'s clock or its zone not known', function (): void {
            $date = CarbonImmutable::parse('2027-01-05');
            $visit = visitDay([[MarkType::Start, '2027-01-05 09:00', true]]);

            expect(WorkedDay::visitStart($date, visitDay([[MarkType::Start, '2027-01-05 09:00', false]]), 540, ['tijuana' => 'America/Tijuana']))->toBeNull()
                ->and(WorkedDay::visitStart($date, visitDay([[MarkType::End, '2027-01-05 09:00', true]]), 540, ['tijuana' => 'America/Tijuana']))->toBeNull()
                ->and(WorkedDay::visitStart($date, $visit, null, ['tijuana' => 'America/Tijuana']))->toBeNull()
                ->and(WorkedDay::visitStart($date, $visit, 540, ['tijuana' => 'America/Monterrey']))->toBeNull()
                ->and(WorkedDay::visitStart($date, $visit, 540, []))->toBeNull()
                ->and(WorkedDay::visitStart($date, [], 540, ['tijuana' => 'America/Tijuana']))->toBeNull();
        });

        it('falls back to the zone of the mark when the visited center\'s is not known', function (): void {
            expect(WorkedDay::hours(CarbonImmutable::parse('2027-01-05'), visitDay([[MarkType::Start, '2027-01-05 09:00', true]]), lateSchedule(), 10)->lateMinutes)->toBe(120);
        });
    });

    it('counts the hours of a night across a change of time from the instants', function (string $start, string $end, int $minutes): void {
        $marks = dayOfMarks([
            [MarkType::Start, CarbonImmutable::parse($start, 'America/Tijuana')->utc()->format('Y-m-d H:i')],
            [MarkType::End, CarbonImmutable::parse($end, 'America/Tijuana')->utc()->format('Y-m-d H:i')],
        ], 'America/Tijuana');

        expect(WorkedDay::hours(CarbonImmutable::parse($start, 'America/Tijuana'), $marks, null)->workedMinutes)->toBe($minutes);
    })->with([
        '22:00 to 06:00 over the 25-hour day of 1 November' => ['2026-10-31 22:00', '2026-11-01 06:00', 540],
        '22:00 to 06:00 over the 23-hour day of 8 March' => ['2026-03-07 22:00', '2026-03-08 06:00', 420],
    ]);
});

it('says whether the day is still going: its last mark is the last of the person, and it started yesterday or today where it is read', function (string $day, string $now, string $timezone, ?string $latest, bool $open): void {
    test()->travelTo(CarbonImmutable::parse($now, $timezone));
    $marks = array_map(function (string $id): AttendanceMark {
        $mark = new AttendanceMark(['type' => MarkType::Start, 'marked_at' => CarbonImmutable::parse('2027-01-05 08:00', 'UTC'), 'timezone' => 'America/Mexico_City']);
        $mark->id = $id;

        return $mark;
    }, ['first', 'last']);

    expect(WorkedDay::stillOpen($marks, CarbonImmutable::parse($day), $latest, $timezone))->toBe($open)
        ->and(WorkedDay::stillOpen([], CarbonImmutable::parse($day), $latest, $timezone))->toBeFalse();
})->with([
    'today' => ['2027-01-05', '2027-01-05 23:59', 'America/Mexico_City', 'last', true],
    'the last minute of the day after' => ['2027-01-05', '2027-01-06 23:59', 'America/Mexico_City', 'last', true],
    'two days after' => ['2027-01-05', '2027-01-07 00:00', 'America/Mexico_City', 'last', false],
    'two days after in UTC, the day after in Tijuana' => ['2027-01-05', '2027-01-06 22:00', 'America/Tijuana', 'last', true],
    'a mark of another day after it' => ['2027-01-05', '2027-01-05 23:59', 'America/Mexico_City', 'another', false],
    'not its last mark' => ['2027-01-05', '2027-01-05 23:59', 'America/Mexico_City', 'first', false],
    'no marks read' => ['2027-01-05', '2027-01-05 23:59', 'America/Mexico_City', null, false],
]);
