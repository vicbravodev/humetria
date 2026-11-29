<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Surveys\Enums\PriorityQuadrant;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Support\Definition\Question;

/**
 * «Qué atender primero»: each scale and matrix row the scope shows (see Scope::items()), by its favorable share and its
 * weight on the main question, the Pearson correlation of their answers within the same anonymous responses (one row is one
 * response, so nothing links rows to one another nor to anyone). Its boxes are relative to the survey: its average favorable
 * and its median weight. The average is the one the findings use (Scope::averageFavorable()): every item shown, weighed or not.
 *
 * It needs the main question shown with the index's floor of responses (30 by default; in an identified survey too, since a
 * correlation over fewer says nothing). A row enters with that floor of responses that answered both questions, and never
 * fewer than the minimum per group; a row whose answers never vary weighs nothing and is left out.
 */
final readonly class PriorityMatrix
{
    /** A sum of squared deviations under this is float noise, not variation. */
    private const float NOISE = 1e-9; // @pest-mutate-ignore: DecrementFloat,IncrementFloat

    /** @param  list<array{questionKey: string, row: int|null, favorable: int, weight: float, quadrant: PriorityQuadrant}>  $points */
    private function __construct(public int $average, public float $medianWeight, public array $points) {}

    public static function for(Application|ApplicationPool $of): ?self
    {
        $scope = $of instanceof Application ? Scope::application($of) : Scope::pool($of);
        $main = $scope?->definition->mainQuestion();
        if ($scope === null || $main === null || ! self::enough($scope, $scope->result($main)->base ?? 0)) {
            return null;
        }

        $weighed = [];
        foreach ($scope->items() as $item) {
            $pairs = [];
            foreach ($scope->rowsByApplication($main, $item['question']) as $application) {
                $own = self::pairs($application['rows'], $main, $item['question'], $item['row']);
                // An application's pairs enter a sum only when they reach its own minimum.
                if ($application['thresholds']->met(count($own))) {
                    array_push($pairs, ...$own);
                }
            }
            $weight = self::enough($scope, count($pairs)) ? self::pearson($pairs) : null;
            if ($weight !== null) {
                $weighed[] = ['questionKey' => $item['question']->key, 'row' => $item['row'], 'favorable' => $item['favorable'], 'weight' => round($weight, 2)];
            }
        }
        if ($weighed === []) {
            return null;
        }

        // The same average as the findings: every item shown, weighed or not.
        $average = $scope->averageFavorable() ?? 0;
        $median = self::median(array_column($weighed, 'weight'));

        return new self($average, $median, array_map(
            fn (array $point): array => [...$point, 'quadrant' => self::quadrant($point['favorable'], $point['weight'], $average, $median)],
            $weighed,
        ));
    }

    /**
     * What each response answered to the subject and to the main question, where it answered both.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{int|float, int|float}>
     */
    private static function pairs(array $rows, Question $main, Question $question, ?int $row): array
    {
        $pairs = [];
        foreach ($rows as $answers) {
            $x = Scope::valueIn($answers, $question, $row);
            $y = Scope::valueIn($answers, $main);
            if ($x !== null && $y !== null) {
                $pairs[] = [$x, $y];
            }
        }

        return $pairs;
    }

    /**
     * The Pearson correlation of the pairs, from -1 to 1; null when either side never varies.
     *
     * @param  list<array{int|float, int|float}>  $pairs
     */
    public static function pearson(array $pairs): ?float
    {
        $n = count($pairs);
        if ($n === 0) {
            return null;
        }
        // Centered on the means, so a side that never varies (a matrix whose rows always average 10/3) sums to about zero
        // instead of float noise; under NOISE it counts as never varying.
        $mx = array_sum(array_column($pairs, 0)) / $n;
        $my = array_sum(array_column($pairs, 1)) / $n;
        [$sxx, $syy, $sxy] = [0.0, 0.0, 0.0];
        foreach ($pairs as [$x, $y]) {
            [$sxx, $syy, $sxy] = [$sxx + ($x - $mx) ** 2, $syy + ($y - $my) ** 2, $sxy + ($x - $mx) * ($y - $my)];
        }

        return $sxx < self::NOISE || $syy < self::NOISE ? null : $sxy / sqrt($sxx * $syy);
    }

    /** @param  non-empty-list<float>  $values */
    public static function median(array $values): float
    {
        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 === 1 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    /** The box of a question: the average counts as above it, the median as weighing much. */
    public static function quadrant(float $favorable, float $weight, float $average, float $median): PriorityQuadrant
    {
        $above = $favorable >= $average;

        return $weight >= $median
            ? ($above ? PriorityQuadrant::Maintain : PriorityQuadrant::ImproveFirst)
            : ($above ? PriorityQuadrant::Secondary : PriorityQuadrant::Watch);
    }

    /** Whether $n responses reach the index's floor and the minimum per group of the scope. */
    private static function enough(Scope $scope, int $n): bool
    {
        return $n >= config()->integer('surveys.min_recommend') && $scope->groups->met($n);
    }
}
