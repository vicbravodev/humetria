<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Actions\BuildAuthorityReport;
use App\Modules\Attendance\Data\AuthorityRow;
use Carbon\CarbonImmutable;

/**
 * The report for the authority laid out to be read on paper (criterio 6.1): everyone of the period, person by person, each
 * with their totals and their days, the hours written for people and what an inspector should notice in words. Never a
 * position, a coordinate or a device: it is made only of the report's rows.
 */
final class PrintableReport
{
    /** A notice on this many days or more of a person is said once, with its days, above their table. */
    private const int RECURRING_FROM = 3;

    private const array ANSWERS = ['confirmado' => 'Confirmada', 'objetada' => 'Objetada', 'sin confirmar' => 'Sin confirmar'];

    private const array DECISIONS = ['verified' => 'verificada', 'incorrect' => 'marcada como incorrecta'];

    /** A day away in a word, never the type of the leave (C-22). */
    private const array ABSENCES = ['vacation' => 'Vacaciones', 'leave' => 'Permiso'];

    /** «25 ene 2027 al 31 ene 2027». */
    public static function period(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return self::date($from->toDateString()).' '.$from->year.' al '.self::date($to->toDateString()).' '.$to->year;
    }

    /**
     * @param  iterable<AuthorityRow>  $rows  by person and date
     * @param  array<string, string>  $kinds  how each mark was made, by its id
     * @return array{ticks: list<array{x: float, label: string}>, people: list<array{name: string, curp: string, jobTitle: string, totals: array<string, string>, recurring: list<string>, days: list<array<string, mixed>>}>, totals: array<string, string>}
     */
    public static function of(iterable $rows, array $kinds = []): array
    {
        $byPerson = [];

        foreach ($rows as $row) {
            $byPerson[$row->employeeId][] = $row;
        }

        $all = array_merge(...array_values($byPerson));
        $window = PrintTrack::window($all);

        return [
            'ticks' => PrintTrack::ticks($window),
            'people' => array_values(array_map(fn (array $days): array => self::person($days, $window, $kinds), $byPerson)),
            'totals' => [...self::totals($all), 'people' => self::counted(count($byPerson), 'persona', 'personas')],
        ];
    }

    /**
     * @param  non-empty-list<AuthorityRow>  $days
     * @param  array{from: int, to: int}  $window
     * @param  array<string, string>  $kinds
     * @return array{name: string, curp: string, jobTitle: string, onlyAway: bool, totals: array<string, string>, recurring: list<string>, days: list<array<string, mixed>>}
     */
    private static function person(array $days, array $window, array $kinds): array
    {
        $dates = [];

        foreach ($days as $row) {
            foreach ($row->flags as $flag) {
                $dates[$flag][] = self::date($row->localDate);
            }
        }

        $recurring = array_filter($dates, fn (array $on): bool => count($on) >= self::RECURRING_FROM);

        return [
            'name' => $days[0]->personName,
            // Empty unless the rows were read for the authority, with the person's CURP (Disposiciones de la STPS, Cuarta III).
            'curp' => $days[0]->curp,
            'jobTitle' => $days[0]->jobTitle,
            // Away the whole period: no day with a record to count, only the days away (criterio 6.1).
            'onlyAway' => array_filter($days, fn (AuthorityRow $row): bool => ! self::onlyAway($row)) === [],
            'totals' => self::totals($days),
            'recurring' => array_map(fn (string $flag, array $on): string => "{$flag}: ".implode(', ', $on), array_keys($recurring), array_values($recurring)),
            'days' => array_map(fn (AuthorityRow $row): array => [...self::day($row, array_keys($recurring)), 'track' => PrintTrack::of($row, $window, $kinds)], $days),
        ];
    }

    /** «8 h 23 min», «11 h», «45 min»; a dash for none. */
    public static function duration(int $minutes): string
    {
        if ($minutes === 0) {
            return '—';
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return trim(($hours === 0 ? '' : "{$hours} h").($rest === 0 ? '' : " {$rest} min"));
    }

    /** «lun 25 ene», of a local date Y-m-d. */
    public static function date(string $date): string
    {
        return str_replace('.', '', CarbonImmutable::parse($date, 'UTC')->settings(['locale' => 'es'])->translatedFormat('D j M'));
    }

    /**
     * Of the days with a record: a day away with nothing marked nor corrected is neither a day of the period nor one waiting
     * for an answer; the days away, worked or not, are counted apart (criterio 6.1).
     *
     * @param  list<AuthorityRow>  $all
     * @return array{days: string, worked: string, ordinary: string, double: string, triple: string, confirmed: string, confirmedPercent: string, extra: string, vacation: string, leave: string, away: string}
     */
    private static function totals(array $all): array
    {
        $rows = array_values(array_filter($all, fn (AuthorityRow $row): bool => ! self::onlyAway($row)));
        /** @param callable(AuthorityRow): int $minutes */
        $sum = fn (callable $minutes): int => array_sum(array_map($minutes, $rows));
        $confirmed = count(array_filter($rows, fn (AuthorityRow $row): bool => $row->confirmation === 'confirmado'));
        $count = fn (string $kind): int => count(array_filter($all, fn (AuthorityRow $row): bool => $row->absence === $kind));
        $away = fn (string $kind): string => self::counted($count($kind), 'día', 'días');

        return [
            // Nothing to measure without a day with a record: a dash, never «0 días» nor «0 %».
            'days' => $rows === [] ? '—' : self::counted(count($rows), 'día', 'días'),
            'worked' => self::duration($sum(fn (AuthorityRow $row): int => $row->workedMinutes)),
            'ordinary' => self::duration($sum(fn (AuthorityRow $row): int => $row->ordinaryMinutes)),
            'double' => self::duration($sum(fn (AuthorityRow $row): int => $row->doubleMinutes)),
            'triple' => self::duration($sum(fn (AuthorityRow $row): int => $row->tripleMinutes)),
            'confirmed' => $rows === [] ? 'Nada que confirmar' : "{$confirmed} de ".count($rows),
            'confirmedPercent' => $rows === [] ? '—' : (int) round($confirmed * 100 / count($rows)).' %',
            'extra' => self::duration($sum(fn (AuthorityRow $row): int => $row->doubleMinutes + $row->tripleMinutes)),
            'vacation' => $away('vacation'),
            'leave' => $away('leave'),
            'away' => self::awayPhrase($count('vacation'), $count('leave')),
        ];
    }

    /** «2 días de vacaciones y 1 de permiso», leaving out the kind with none; empty with no day away. */
    private static function awayPhrase(int $vacation, int $leave): string
    {
        $days = fn (int $count): string => self::counted($count, 'día', 'días');

        return match (true) {
            $vacation === 0 && $leave === 0 => '',
            $leave === 0 => $days($vacation).' de vacaciones',
            $vacation === 0 => $days($leave).' de permiso',
            default => $days($vacation)." de vacaciones y {$leave} de permiso",
        };
    }

    /** «Vacaciones» or «Permiso»; null on a day the person was not away. */
    private static function away(AuthorityRow $row): ?string
    {
        return self::ABSENCES[$row->absence ?? ''] ?? null;
    }

    /** A day of vacations or a leave with nothing marked nor corrected in it: only the reason the person did not mark. */
    private static function onlyAway(AuthorityRow $row): bool
    {
        return $row->absence !== null && $row->marks === [] && $row->corrections === [];
    }

    private static function counted(int $count, string $one, string $many): string
    {
        return $count.' '.($count === 1 ? $one : $many);
    }

    /**
     * @param  list<string>  $saidAbove  the notices said once above the person's table
     * @return array<string, mixed>
     */
    private static function day(AuthorityRow $row, array $saidAbove): array
    {
        $nextDay = $row->endDate !== null && $row->endDate !== $row->localDate;

        return [
            'date' => self::date($row->localDate),
            'start' => $row->start ?? '—',
            'end' => $row->end === null ? '—' : $row->end.($nextDay ? ' (+1)' : ''),
            'breaks' => self::duration($row->breakMinutes),
            'worked' => self::duration($row->workedMinutes),
            'ordinary' => self::duration($row->ordinaryMinutes),
            'double' => self::duration($row->doubleMinutes),
            'triple' => self::duration($row->tripleMinutes),
            'evidence' => $row->evidence,
            // «Vacaciones» or «Permiso» in place of la línea del día, on a day with nothing else to show.
            'absence' => self::onlyAway($row) ? self::away($row) : null,
            'answer' => self::ANSWERS[$row->confirmation] ?? $row->confirmation,
            'notes' => self::notes($row, $saidAbove),
        ];
    }

    /**
     * @param  list<string>  $saidAbove
     * @return list<string>
     */
    private static function notes(AuthorityRow $row, array $saidAbove): array
    {
        return [
            // Said in place of la línea del día when the day holds nothing else.
            ...(self::away($row) === null || self::onlyAway($row) ? [] : [self::away($row)]),
            ...($row->lateMinutes === null || $row->lateMinutes === 0 ? [] : ['Retardo de '.self::duration($row->lateMinutes)]),
            ...($row->restDayMinutes === 0 ? [] : ['Trabajo en día de descanso: '.self::duration($row->restDayMinutes)]),
            ...$row->corrections,
            ...array_diff($row->flags, $saidAbove),
            // Where its overtime stands (criterio 2.10), always on its day: it is not a flag, so never said above the table.
            ...array_filter([BuildAuthorityReport::OVERTIME_APPROVALS[$row->overtimeApproval ?? ''] ?? null]),
            ...array_map(fn (array $review): string => "Marca de las {$review['time']} sin conexión: ".(self::DECISIONS[$review['decision']] ?? $review['decision'])." por {$review['reviewer']} el {$review['reviewedAt']}", $row->reviews),
        ];
    }
}
