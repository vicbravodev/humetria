<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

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

    /** «25 ene 2027 al 31 ene 2027». */
    public static function period(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return self::date($from->toDateString()).' '.$from->year.' al '.self::date($to->toDateString()).' '.$to->year;
    }

    /** The sheet's folio: the year and the end of the id of its entry in the audit trail, so it can be found there. */
    public static function folio(string $auditId, CarbonImmutable $at): string
    {
        return 'AST-'.$at->year.'-'.strtoupper(substr(str_replace('-', '', $auditId), -8));
    }

    /** A text quoted inside a CSS string of the sheet's page headers: nothing in it can end the string or the style block. */
    public static function cssText(string $text): string
    {
        return str_replace(['\\', '"', '<', '>', "\n", "\r"], ['', '”', '‹', '›', ' ', ' '], $text);
    }

    /**
     * @param  iterable<AuthorityRow>  $rows  by person and date
     * @param  array<string, string>  $kinds  how each mark was made, by its id
     * @return array{ticks: list<array{x: float, label: string}>, people: list<array{name: string, jobTitle: string, totals: array<string, string>, recurring: list<string>, days: list<array<string, mixed>>}>, totals: array<string, string>}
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
     * @return array{name: string, jobTitle: string, totals: array<string, string>, recurring: list<string>, days: list<array<string, mixed>>}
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
            'jobTitle' => $days[0]->jobTitle,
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
     * @param  list<AuthorityRow>  $rows
     * @return array{days: string, worked: string, ordinary: string, double: string, triple: string, confirmed: string, confirmedPercent: string, extra: string}
     */
    private static function totals(array $rows): array
    {
        /** @param callable(AuthorityRow): int $minutes */
        $sum = fn (callable $minutes): int => array_sum(array_map($minutes, $rows));
        $confirmed = count(array_filter($rows, fn (AuthorityRow $row): bool => $row->confirmation === 'confirmado'));

        return [
            'days' => self::counted(count($rows), 'día', 'días'),
            'worked' => self::duration($sum(fn (AuthorityRow $row): int => $row->workedMinutes)),
            'ordinary' => self::duration($sum(fn (AuthorityRow $row): int => $row->ordinaryMinutes)),
            'double' => self::duration($sum(fn (AuthorityRow $row): int => $row->doubleMinutes)),
            'triple' => self::duration($sum(fn (AuthorityRow $row): int => $row->tripleMinutes)),
            'confirmed' => "{$confirmed} de ".count($rows),
            'confirmedPercent' => ($rows === [] ? 0 : (int) round($confirmed * 100 / count($rows))).' %',
            'extra' => self::duration($sum(fn (AuthorityRow $row): int => $row->doubleMinutes + $row->tripleMinutes)),
        ];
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
            ...($row->absence === null ? [] : [$row->absence]),
            ...($row->lateMinutes === null || $row->lateMinutes === 0 ? [] : ['Retardo de '.self::duration($row->lateMinutes)]),
            ...($row->restDayMinutes === 0 ? [] : ['Trabajo en día de descanso: '.self::duration($row->restDayMinutes)]),
            ...$row->corrections,
            ...array_diff($row->flags, $saidAbove),
            ...array_map(fn (array $review): string => "Marca de las {$review['time']} sin conexión: ".(self::DECISIONS[$review['decision']] ?? $review['decision'])." por {$review['reviewer']} el {$review['reviewedAt']}", $row->reviews),
        ];
    }
}
