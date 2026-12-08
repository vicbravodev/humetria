<?php

declare(strict_types=1);

use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Enums\EvidenceLevel;
use App\Modules\Signatures\Enums\SignatureMethod;

mutates(Stroke::class);

/**
 * A stroke in the box of 1000 × 400 with the given lines.
 *
 * @param  array<mixed>  $strokes
 * @return array<string, mixed>
 */
function strokeInput(array $strokes): array
{
    return ['w' => 1000, 'h' => 400, 'strokes' => $strokes];
}

/** @return list<array{int, int}> */
function strokeLine(int $points): array
{
    return array_map(fn (int $i): array => [$i % 1001, $i % 401], range(0, $points - 1));
}

it('refuses anything that is not a stroke of coordinates inside the box', function (mixed $input): void {
    expect(Stroke::fromInput($input))->toBeNull();
})->with([
    'nothing' => [null],
    'a string' => ['[[0,0],[1,1]]'],
    'no lines' => [strokeInput([])],
    'the lines are not a list' => [strokeInput(['a' => [[0, 0], [1, 1]]])],
    '41 lines' => [strokeInput(array_fill(0, 41, [[0, 0], [1, 1]]))],
    'a line that is not a list' => [strokeInput(['x'])],
    'a line of one point' => [strokeInput([[[0, 0]]])],
    'a line of 501 points' => [strokeInput([strokeLine(501)])],
    '4001 points in all' => [strokeInput([...array_fill(0, 7, strokeLine(500)), strokeLine(499), strokeLine(2)])],
    'a point past the width' => [strokeInput([[[1001, 0], [0, 0]]])],
    'a point past the height' => [strokeInput([[[0, 401], [0, 0]]])],
    'a negative x' => [strokeInput([[[-1, 0], [0, 0]]])],
    'a negative y' => [strokeInput([[[0, -1], [0, 0]]])],
    'a float' => [strokeInput([[[0.5, 0], [0, 0]]])],
    'a numeric string' => [strokeInput([[['1', 0], [0, 0]]])],
    'a point with pressure or time' => [strokeInput([[[0, 0, 5], [1, 1]]])],
    'a point of one number' => [strokeInput([[[0], [1, 1]]])],
    'a point with keys' => [strokeInput([[['x' => 0, 'y' => 0], [1, 1]]])],
    'a point that is not a pair' => [strokeInput([[5, [1, 1]]])],
    'another width' => [['w' => 500, 'h' => 400, 'strokes' => [[[0, 0], [1, 1]]]]],
    'another height' => [['w' => 1000, 'h' => 200, 'strokes' => [[[0, 0], [1, 1]]]]],
    'no box' => [['strokes' => [[[0, 0], [1, 1]]]]],
    'no height' => [['w' => 1000, 'strokes' => [[[0, 0], [1, 1]]], 'x' => 400]],
    'an extra key' => [[...strokeInput([[[0, 0], [1, 1]]]), 'pressure' => [1, 2]]],
]);

it('keeps a valid stroke exactly, at every limit', function (array $input): void {
    expect(Stroke::fromInput($input)?->toArray())->toBe($input);
})->with([
    'two points' => [strokeInput([[[0, 0], [1000, 400]]])],
    '40 lines' => [strokeInput(array_fill(0, 40, [[0, 0], [1, 1]]))],
    'a line of 500 points' => [strokeInput([strokeLine(500)])],
    '4000 points in all' => [strokeInput(array_fill(0, 8, strokeLine(500)))],
]);

it('reads a stroke whose keys come in another order, as Postgres gives back a jsonb', function (): void {
    expect(Stroke::fromInput(['h' => 400, 'strokes' => [[[0, 0], [1, 1]]], 'w' => 1000])?->toArray())
        ->toBe(strokeInput([[[0, 0], [1, 1]]]));
});

it('hashes the stroke the same every time, and another stroke differently', function (): void {
    $input = strokeInput([[[0, 0], [10, 20]], [[5, 5], [6, 7], [8, 9]]]);
    $stroke = Stroke::fromInput($input);

    expect($stroke?->sha256())->toBe(hash('sha256', '{"w":1000,"h":400,"strokes":[[[0,0],[10,20]],[[5,5],[6,7],[8,9]]]}'))
        ->and(Stroke::fromInput($input)?->sha256())->toBe($stroke?->sha256())
        ->and(Stroke::fromInput(strokeInput([[[0, 0], [10, 21]]]))?->sha256())->not->toBe($stroke?->sha256());
});

it('names each method and its level of evidence', function (string $method, string $level, string $label): void {
    expect(SignatureMethod::from($method)->level())->toBe(EvidenceLevel::from($level))
        ->and(SignatureMethod::from($method)->label())->toBe($label);
})->with([
    'the person\'s key' => ['worker_key', 'strong', 'Firmado con su llave'],
    'the account\'s key' => ['account_key', 'strong', 'Firmado con su llave'],
    'the phone of the app' => ['app_key', 'strong', 'Firmado con su llave'],
    'the badge on the tablet' => ['badge', 'medium', 'Firmado en la tableta'],
]);
