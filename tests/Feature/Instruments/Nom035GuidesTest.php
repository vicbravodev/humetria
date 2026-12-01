<?php

declare(strict_types=1);

use App\Modules\Instruments\Contracts\Nom035Guides;
use App\Modules\Instruments\Support\Nom035GuideRule;

mutates(Nom035GuideRule::class);

/**
 * NOM-035 (num. 4.4 and 2): up to 15 workers, Guía I; 16 to 50, Guías I and II; more than 50, Guías I and III.
 * Guía I applies to everyone; with nobody, nothing applies yet.
 */
it('says which guides apply to a work center by its number of workers', function (int $workers, array $guides): void {
    expect(resolve(Nom035Guides::class)->for($workers))->toBe($guides);
})->with([
    'nobody' => [0, []],
    'one' => [1, ['I']],
    'fifteen' => [15, ['I']],
    'sixteen' => [16, ['I', 'II']],
    'fifty' => [50, ['I', 'II']],
    'fifty-one' => [51, ['I', 'III']],
    'a thousand' => [1000, ['I', 'III']],
]);

it('names the instruments a work center applies by its number of workers', function (int $workers, array $instruments): void {
    expect(resolve(Nom035Guides::class)->instruments($workers))->toBe($instruments);
})->with([
    'nobody' => [0, []],
    'fifteen' => [15, ['nom035.guide-i']],
    'sixteen' => [16, ['nom035.guide-i', 'nom035.guide-ii']],
    'fifty' => [50, ['nom035.guide-i', 'nom035.guide-ii']],
    'fifty-one' => [51, ['nom035.guide-i', 'nom035.guide-iii']],
]);

// N35-1: an evaluation applied for a smaller center does not cover the guide its size asks for today; Guía III covers II.
it('says which risk guide a center owes when it grew past what its evaluation applied', function (int $workers, array $applied, ?string $owed): void {
    expect(resolve(Nom035Guides::class)->outgrown($applied, $workers))->toBe($owed);
})->with([
    'fifteen, Guía I' => [15, ['nom035.guide-i'], null],
    'sixteen, Guía I' => [16, ['nom035.guide-i'], 'II'],
    'fifty, Guía II' => [50, ['nom035.guide-i', 'nom035.guide-ii'], null],
    'fifty-one, Guía II' => [51, ['nom035.guide-i', 'nom035.guide-ii'], 'III'],
    'fifty-one, Guía I' => [51, ['nom035.guide-i'], 'III'],
    'fifty-one, Guía III' => [51, ['nom035.guide-i', 'nom035.guide-iii'], null],
    'shrank to forty, Guía III' => [40, ['nom035.guide-i', 'nom035.guide-iii'], null],
    'shrank to ten, Guía II' => [10, ['nom035.guide-i', 'nom035.guide-ii'], null],
    'nobody' => [0, ['nom035.guide-i'], null],
]);
