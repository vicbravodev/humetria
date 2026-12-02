<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Data\AuthorityRow;
use Carbon\CarbonImmutable;

/**
 * La línea del día on paper (the panel's DayTrack, drawn by the server): one day on an axis of hours shared by every row of
 * the sheet, the stretches worked, the overtime as their tail, the pauses, the stretch without an end and each mark by how
 * it was made. Percentages of the window, so the sheet places them with SVG attributes (the CSP allows no style attribute).
 */
final class PrintTrack
{
    private const int HOUR = 60;

    private const int MIN_SPAN = 600;

    private const array NAMES = ['start' => 'Entrada', 'break_start' => 'inicio de pausa', 'break_end' => 'fin de pausa', 'end' => 'salida'];

    /**
     * The whole hours around every mark of the rows, with one to spare on each side, at least ten hours wide.
     *
     * @param  iterable<AuthorityRow>  $rows
     * @return array{from: int, to: int}
     */
    public static function window(iterable $rows): array
    {
        $all = [];

        foreach ($rows as $row) {
            foreach ($row->marks as $mark) {
                $all[] = self::minutes($row, $mark);
            }
        }

        $lowest = $all === [] ? 9 * self::HOUR : min($all);
        $highest = $all === [] ? 17 * self::HOUR : max($all);
        $from = intdiv($lowest, self::HOUR) * self::HOUR - self::HOUR;
        $to = (int) ceil($highest / self::HOUR) * self::HOUR + self::HOUR;

        return ['from' => $from, 'to' => max($to, $from + self::MIN_SPAN)];
    }

    /**
     * @param  array{from: int, to: int}  $window
     * @return list<array{x: float, label: string}>
     */
    public static function ticks(array $window): array
    {
        $ticks = [];

        for ($at = $window['from']; $at <= $window['to']; $at += 2 * self::HOUR) {
            $ticks[] = ['x' => self::percent($at, $window), 'label' => sprintf('%02d', intdiv($at, self::HOUR) % 24)];
        }

        return $ticks;
    }

    /**
     * @param  array{from: int, to: int}  $window
     * @param  array<string, string>  $kinds  how each mark was made, by its id
     * @return array{segments: list<array{kind: string, x: float, width: float}>, marks: list<array{kind: string, x: float, time: string}>, said: string}
     */
    public static function of(AuthorityRow $row, array $window, array $kinds = []): array
    {
        $marks = [];
        $said = [];

        foreach ($row->marks as $mark) {
            $marks[] = ['kind' => $kinds[$mark['id']] ?? 'online', 'x' => self::percent(self::minutes($row, $mark), $window), 'time' => $mark['time']];
            $said[] = (self::NAMES[$mark['type']] ?? $mark['type']).' '.$mark['time'];
        }

        return ['segments' => self::segments($row, $window), 'marks' => $marks, 'said' => implode(', ', $said)];
    }

    /**
     * @param  array{from: int, to: int}  $window
     * @return list<array{kind: string, x: float, width: float}>
     */
    private static function segments(AuthorityRow $row, array $window): array
    {
        $stretches = [];

        foreach ($row->marks as $index => $mark) {
            $next = $row->marks[$index + 1] ?? null;

            if ($next !== null) {
                $stretches[] = [in_array($mark['type'], ['break_start', 'end'], true) ? 'pause' : 'worked', self::minutes($row, $mark), self::minutes($row, $next)];
            }
        }

        $overtime = $row->doubleMinutes + $row->tripleMinutes;
        $extra = $row->workedMinutes > LegalLimits::DAY_TOTAL_MAX ? 'excess' : 'overtime';
        $cut = [];

        // From the end of the day backwards: the overtime is the last minutes worked.
        foreach (array_reverse($stretches) as [$kind, $from, $to]) {
            $tail = $kind === 'worked' ? min($overtime, $to - $from) : 0;
            $overtime -= $tail;

            if ($tail > 0) {
                $cut[] = [$extra, $to - $tail, $to];
            }

            if ($to - $tail > $from) {
                $cut[] = [$kind, $from, $to - $tail];
            }
        }

        $segments = array_map(fn (array $part): array => ['kind' => $part[0], 'x' => self::percent($part[1], $window), 'width' => round(($part[2] - $part[1]) * 100 / ($window['to'] - $window['from']), 2)], array_reverse($cut));
        $first = $row->marks[0] ?? null;
        $last = $row->marks === [] ? null : $row->marks[count($row->marks) - 1];

        if ($first !== null && $first['type'] !== 'start') {
            // The start is missing: the open stretch ends at the first mark.
            array_unshift($segments, ['kind' => 'open', 'x' => round(self::percent(self::minutes($row, $first), $window) - 6.0, 2), 'width' => 6.0]);
        }

        if ($last !== null && $last['type'] !== 'end') {
            // Short and never reaching an hour: nothing says when it ended.
            $segments[] = ['kind' => 'open', 'x' => self::percent(self::minutes($row, $last), $window), 'width' => 6.0];
        }

        return $segments;
    }

    /**
     * @param  array{id: string, type: string, date: string, time: string}  $mark
     */
    private static function minutes(AuthorityRow $row, array $mark): int
    {
        $days = (int) CarbonImmutable::parse($row->localDate, 'UTC')->diffInDays(CarbonImmutable::parse($mark['date'], 'UTC'));
        [$hours, $minutes] = array_map(intval(...), explode(':', $mark['time']) + [1 => '0']);

        return $days * 24 * self::HOUR + $hours * self::HOUR + $minutes;
    }

    /**
     * @param  array{from: int, to: int}  $window
     */
    private static function percent(int $minutes, array $window): float
    {
        return round(($minutes - $window['from']) * 100 / ($window['to'] - $window['from']), 2);
    }
}
