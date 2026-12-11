<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Leave\Contracts\Absences;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Tenancy\Contracts\Companies;
use App\Support\StatutoryHolidays;
use Carbon\CarbonImmutable;

/**
 * The next days of a person, today first, at the clock of their center (contract docs/api/jornada.md §6): what each agrees and
 * the instant it starts and ends, so the phone can remind them to mark without reckoning zones. A day off says why: a holiday
 * (those of LFT art. 74, and with Vacaciones y permisos also the ones the company set there), approved vacations or a leave; it
 * and the days before the person was hired have no schedule. Three queries for the week.
 */
final readonly class UpcomingDays
{
    public const int DAYS = 7;

    public function __construct(private Absences $absences, private Companies $companies) {}

    /**
     * @return list<array{date: string, off: 'holiday'|'vacation'|'leave'|null, schedule: array{start: string|null, minutes: int, lunchMinutes: int|null, lunchCountedMinutes: int|null, lunchRule: string|null, startsAt: string|null, endsAt: string|null}|null}>
     */
    public function of(RosterEntry $person, string $timezone): array
    {
        $first = CarbonImmutable::now($timezone)->startOfDay();
        $last = $first->addDays(self::DAYS - 1);
        $timeline = ScheduleTimeline::of([$person->id]);
        $holidays = $this->companies->current()->allows('vacations') ? $this->absences->holidaysBetween($first, $last) : self::ofLaw($first, $last);
        $away = [];

        foreach ($this->absences->between($first, $last, [$person->id]) as $absence) {
            for ($day = $absence->from; $day->lte($absence->to); $day = $day->addDay()) {
                $away[$day->toDateString()] = $absence->kind;
            }
        }

        $days = [];

        for ($offset = 0; $offset < self::DAYS; $offset++) {
            $date = $first->addDays($offset);
            $key = $date->toDateString();
            $off = in_array($key, $holidays, true) ? 'holiday' : ($away[$key] ?? null);
            $hired = $person->hiredOn === null || $person->hiredOn->toDateString() <= $key;
            $agreed = $off === null && $hired ? AgreedDay::of($timeline->on($person->id, $date), $date) : null;

            $days[] = ['date' => $key, 'off' => $off, 'schedule' => $agreed === null ? null : [...$agreed, ...self::instants($agreed, $key, $timezone)]];
        }

        return $days;
    }

    /**
     * The holidays of LFT art. 74 alone, in a company without Vacaciones y permisos (Victor, 2026-12-11): its own days are set
     * in that module. The week can cross into the next year.
     *
     * @return list<string>
     */
    private static function ofLaw(CarbonImmutable $first, CarbonImmutable $last): array
    {
        $days = array_merge(StatutoryHolidays::for($first->year), StatutoryHolidays::for($last->year));

        return array_values(array_filter(array_unique($days), fn (string $day): bool => $first->toDateString() <= $day && $day <= $last->toDateString()));
    }

    /**
     * When the day starts and when it ends: its minutes and the part of its lunch that is not worked after its start.
     *
     * @param  array{start: string|null, minutes: int, lunchMinutes: int|null, lunchCountedMinutes: int|null}  $agreed
     * @return array{startsAt: string|null, endsAt: string|null}
     */
    private static function instants(array $agreed, string $date, string $timezone): array
    {
        if ($agreed['start'] === null) {
            return ['startsAt' => null, 'endsAt' => null];
        }

        $starts = CarbonImmutable::parse("{$date} {$agreed['start']}", $timezone)->utc();
        $lunchOff = ($agreed['lunchMinutes'] ?? 0) - ($agreed['lunchCountedMinutes'] ?? 0);

        return ['startsAt' => $starts->toIso8601ZuluString(), 'endsAt' => $starts->addMinutes($agreed['minutes'] + $lunchOff)->toIso8601ZuluString()];
    }
}
