<?php

declare(strict_types=1);

use App\Modules\Expenses\Support\DraftRetention;
use Carbon\CarbonImmutable;

mutates(DraftRetention::class);

// How long Gastos keeps what a person saves to ask for later (plan «Por enviar», §5): days of Mexico City's calendar.

it('counts a moment on its day in Mexico City', function (string $moment, string $day): void {
    expect(DraftRetention::day(CarbonImmutable::parse($moment))->toDateTimeString())->toBe($day)
        ->and(DraftRetention::day(CarbonImmutable::parse($moment))->timezone->getName())->toBe('America/Mexico_City');
})->with([
    'late at night' => ['2026-11-21 05:59:59', '2026-11-20 00:00:00'],
    'the next morning' => ['2026-11-21 06:00:00', '2026-11-21 00:00:00'],
]);

it('drops an expense 90 days after its last change, never before 7 days after the warning', function (string $touched, ?string $warned, string $gone): void {
    $this->travelTo('2026-11-20 07:10:00');

    expect(DraftRetention::prunedOn(CarbonImmutable::parse($touched), $warned === null ? null : CarbonImmutable::parse($warned))->toDateString())->toBe($gone);
})->with([
    'the 90 days end later' => ['2026-09-01 18:00:00', '2026-11-20 07:10:00', '2026-11-30'],
    'the 7 days end later' => ['2026-08-01 18:00:00', '2026-11-20 07:10:00', '2026-11-27'],
    'the same day' => ['2026-08-28 18:00:00', '2026-11-20 07:10:00', '2026-11-27'],
    'not warned yet: as if warned now' => ['2026-08-01 18:00:00', null, '2026-11-27'],
]);

it('says where the days ago begin, in UTC: whatever happened before then happened that many days ago or more', function (string $now, int $days, string $since): void {
    $this->travelTo($now);

    expect(DraftRetention::daysAgo($days)->toIso8601String())->toBe($since);
})->with([
    // Friday 20 November, 01:10 in Mexico City: 7 days ago is Friday 13 November, so what happened before Saturday 14 at
    // midnight there.
    'a week' => ['2026-11-20 07:10:00', 7, '2026-11-14T06:00:00+00:00'],
    'a day' => ['2026-11-20 07:10:00', 1, '2026-11-20T06:00:00+00:00'],
    'late in the evening' => ['2026-11-21 05:00:00', 7, '2026-11-14T06:00:00+00:00'],
]);
