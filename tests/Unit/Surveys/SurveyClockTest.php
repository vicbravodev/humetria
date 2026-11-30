<?php

declare(strict_types=1);

use App\Modules\Surveys\Support\SurveyClock;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

mutates(SurveyClock::class);

/*
 * The only rule of «today», «already open» and «already closed» for an application: the calendar of Mexico's time
 * (app.display_timezone), never UTC's. At 03:00 UTC of the 2nd it is still the 1st in Mexico.
 */

beforeEach(function (): void {
    config(['app.display_timezone' => 'America/Mexico_City']);
});

it('says today is Mexico\'s day, not UTC\'s', function (string $utc, string $today): void {
    $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));

    expect(SurveyClock::today()->toDateString())->toBe($today)
        ->and(SurveyClock::today()->format('H:i:s'))->toBe('00:00:00');
})->with([
    'the evening in Mexico, already tomorrow in UTC' => ['2027-03-02 03:00:00', '2027-03-01'],
    'the last minute of the day in Mexico' => ['2027-03-02 05:59:59', '2027-03-01'],
    'midnight in Mexico' => ['2027-03-02 06:00:00', '2027-03-02'],
]);

it('opens on its day from 00:00 in Mexico, and not before', function (string $utc, bool $opened): void {
    $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));

    expect(SurveyClock::hasOpened(CarbonImmutable::parse('2027-03-02')))->toBe($opened);
})->with([
    'the day before, at 23:59 in Mexico' => ['2027-03-02 05:59:59', false],
    'its day, at 00:00 in Mexico' => ['2027-03-02 06:00:00', true],
    'a day later' => ['2027-03-03 12:00:00', true],
]);

it('stays open the whole of its last day and closes at 00:00 of the next one in Mexico', function (string $utc, bool $closed): void {
    $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));

    expect(SurveyClock::hasClosed(CarbonImmutable::parse('2027-03-02')))->toBe($closed);
})->with([
    'its last day, at 00:00 in Mexico' => ['2027-03-02 06:00:00', false],
    'its last day, at 23:59 in Mexico (already the 3rd in UTC)' => ['2027-03-03 05:59:59', false],
    'the next day, at 00:00 in Mexico' => ['2027-03-03 06:00:00', true],
]);
