<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\PriorityQuadrant;
use App\Modules\Surveys\Support\Results\PriorityMatrix;

mutates(PriorityMatrix::class);

/*
 * The arithmetic of «Qué atender primero»: the weight of a question is the Pearson correlation of its answers with the
 * main question's over the same responses, and its box is relative to the survey's average favorable and the median weight.
 */

it('weighs a question by its Pearson correlation with the main question', function (): void {
    expect(PriorityMatrix::pearson([[1, 2], [2, 4], [3, 6]]))->toBe(1.0)
        ->and(PriorityMatrix::pearson([[1, 6], [2, 4], [3, 2]]))->toBe(-1.0)
        ->and(round(PriorityMatrix::pearson([[1, 1], [2, 3], [3, 2], [4, 5]]) ?? 0.0, 4))->toBe(0.8315)
        ->and(round(PriorityMatrix::pearson([[10, 5], [10, 4], [0, 4], [0, 1], [8, 5]]) ?? 0.0, 4))->toBe(0.6936);
});

it('weighs nothing that never varies, on either side', function (): void {
    expect(PriorityMatrix::pearson([[1, 3], [2, 3], [3, 3]]))->toBeNull()
        ->and(PriorityMatrix::pearson([[4, 1], [4, 2], [4, 5]]))->toBeNull()
        ->and(PriorityMatrix::pearson([]))->toBeNull()
        // A main question that is always 4.1 or 10/3 (the mean of a matrix's rows): rounding must not make it a correlation.
        ->and(PriorityMatrix::pearson(array_map(fn (int $i): array => [$i % 5 + 1, 4.1], range(1, 30))))->toBeNull()
        ->and(PriorityMatrix::pearson(array_map(fn (int $i): array => [$i % 5 + 1, 10 / 3], range(1, 37))))->toBeNull()
        ->and(PriorityMatrix::pearson(array_map(fn (int $i): array => [4.6, $i % 5 + 1], range(1, 40))))->toBeNull();
});

it('weighs a variation as small as half a point: only float noise counts as never varying', function (): void {
    expect(PriorityMatrix::pearson([[1, 4.0], [2, 4.5]]))->toBe(1.0)
        ->and(PriorityMatrix::pearson([[1, 4.5], [2, 4.0]]))->toBe(-1.0);
});

it('takes the median of the weights, the mean of the two in the middle when they are even', function (): void {
    expect(PriorityMatrix::median([0.3]))->toBe(0.3)
        ->and(PriorityMatrix::median([0.9, 0.1, 0.5]))->toBe(0.5)
        ->and(PriorityMatrix::median([0.6, 0.1, 0.2, 0.9]))->toBe(0.4);
});

it('puts each question in its box: above or below the average, and weighing more or less than the median', function (float $favorable, float $weight, PriorityQuadrant $quadrant): void {
    expect(PriorityMatrix::quadrant($favorable, $weight, 80.0, 0.4))->toBe($quadrant);
})->with([
    'weighs much and is below the average' => [79.9, 0.41, PriorityQuadrant::ImproveFirst],
    'weighs much and is above the average' => [80.1, 0.41, PriorityQuadrant::Maintain],
    'weighs little and is below the average' => [79.9, 0.39, PriorityQuadrant::Watch],
    'weighs little and is above the average' => [80.1, 0.39, PriorityQuadrant::Secondary],
    'exactly the average counts as above it' => [80.0, 0.41, PriorityQuadrant::Maintain],
    'exactly the median counts as weighing much' => [79.9, 0.4, PriorityQuadrant::ImproveFirst],
]);
