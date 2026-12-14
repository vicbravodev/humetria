<?php

declare(strict_types=1);

use App\Modules\Expenses\Support\UndoWindow;
use Carbon\CarbonImmutable;

// How long accounting has to undo one of its decisions (C-29): with no limit, always; otherwise up to N business days of
// Mexico City after the day it decided, the last one included.

mutates(UndoWindow::class);

it('has no last day without a limit, and stays open', function (): void {
    $this->travelTo('2031-01-05 18:00:00');

    expect(UndoWindow::until(CarbonImmutable::parse('2026-11-20 18:00:00'), null))->toBeNull()
        ->and(UndoWindow::open(CarbonImmutable::parse('2026-11-20 18:00:00'), null))->toBeTrue();
});

it('lasts up to N business days after the day it decided, the last one included', function (string $decidedAt, int $days, string $until): void {
    expect(UndoWindow::until(CarbonImmutable::parse($decidedAt), $days)?->toDateString())->toBe($until);
})->with([
    'friday, one day: monday' => ['2026-11-06 18:00:00', 1, '2026-11-09'],
    'over the third monday of november' => ['2026-11-13 18:00:00', 1, '2026-11-17'],
    'five days, a week' => ['2026-11-18 18:00:00', 5, '2026-11-25'],
    // Friday 20 at 23:30 in Mexico City is already Saturday in UTC: the day it decided is Mexico City's.
    'late on a friday of mexico city' => ['2026-11-21 05:30:00', 1, '2026-11-23'],
    // Decided on a Saturday, the days count from Monday.
    'a saturday' => ['2026-11-07 18:00:00', 1, '2026-11-09'],
]);

it('is open up to the end of its last day in mexico city, and closed after', function (string $now, bool $open): void {
    $this->travelTo($now);

    expect(UndoWindow::open(CarbonImmutable::parse('2026-11-06 18:00:00'), 1))->toBe($open);
})->with([
    'the same day' => ['2026-11-06 19:00:00', true],
    'the last day, early' => ['2026-11-09 06:00:00', true],
    // 23:59 of Monday 9 in Mexico City is 05:59 of Tuesday in UTC.
    'the last day, late in mexico city' => ['2026-11-10 05:59:00', true],
    'the day after' => ['2026-11-10 06:00:00', false],
]);
