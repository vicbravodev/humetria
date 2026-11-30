<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

/**
 * Coarsens the cells of an anonymous result (the work center, area, tenure… each row carries) until none is small enough
 * to point at someone, so two groups of different attributes never differ by one to four people. Shared by every module
 * that cuts anonymous answers by more than one attribute.
 */
final class CellGeneralizer
{
    /**
     * Per field in `$order`, counts how many rows share each full combination and drops that field (sets it to null) from
     * the rows whose combination is under the minimum, before counting again for the next field. Counts only grow as fields
     * drop, so one pass leaves every combination at the minimum or fully generalized (the whole company).
     *
     * @param  array<string, array<string, string|null>>  $rows  by row id; every row has the same fields, in the same order
     * @param  list<string>  $order  the fields to drop first, the finest and least useful to act on first
     * @param  Closure(int): bool  $met  whether a group of that many people may be shown
     * @return array<string, array<string, string|null>> the same ids
     */
    public static function generalize(array $rows, array $order, Closure $met): array
    {
        foreach ($order as $field) {
            $counts = array_count_values(array_map(self::key(...), $rows));

            foreach ($rows as $id => $row) {
                if ($row[$field] !== null && ! $met($counts[self::key($row)])) {
                    $rows[$id][$field] = null;
                }
            }
        }

        return self::closeCompanyCell($rows, $met);
    }

    /**
     * Equal for rows that share every field.
     *
     * @param  array<string, string|null>  $row
     */
    public static function key(array $row): string
    {
        return implode('|', array_map(fn (?string $value): string => $value ?? '', $row));
    }

    /**
     * The company-only cell takes part in every subtraction from the company total, so it must be empty or at the
     * minimum: while it is under, the smallest remaining cell (by key on a tie) joins it.
     *
     * @param  array<string, array<string, string|null>>  $rows
     * @param  Closure(int): bool  $met
     * @return array<string, array<string, string|null>>
     */
    private static function closeCompanyCell(array $rows, Closure $met): array
    {
        if ($rows === []) {
            return $rows;
        }
        $none = array_map(fn (): null => null, $rows[array_key_first($rows)]);

        while (true) {
            $counts = array_count_values(array_map(self::key(...), $rows));
            $rest = $counts[self::key($none)] ?? 0;
            unset($counts[self::key($none)]);

            if ($rest === 0 || $met($rest) || $counts === []) {
                return $rows;
            }

            $keys = array_map(strval(...), array_keys($counts));
            usort($keys, fn (string $a, string $b): int => [$counts[$a], $a] <=> [$counts[$b], $b]);

            foreach ($rows as $id => $row) {
                if (self::key($row) === $keys[0]) {
                    $rows[$id] = $none;
                }
            }
        }
    }
}
