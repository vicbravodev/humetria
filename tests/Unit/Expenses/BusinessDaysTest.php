<?php

declare(strict_types=1);

use App\Modules\Expenses\Support\BusinessDays;
use App\Modules\Expenses\Support\StatutoryHolidays;
use Carbon\CarbonImmutable;

mutates(BusinessDays::class);
mutates(StatutoryHolidays::class);

function businessDay(string $day): CarbonImmutable
{
    return CarbonImmutable::parse($day);
}

it('gives the rest days of LFT art. 74 of a year, in order', function (int $year, array $days): void {
    expect(StatutoryHolidays::for($year))->toBe($days);
})->with([
    // 1 October 2024 and 2030: the federal executive changes (fraction VII).
    [2024, ['2024-01-01', '2024-02-05', '2024-03-18', '2024-05-01', '2024-09-16', '2024-10-01', '2024-11-18', '2024-12-25']],
    [2026, ['2026-01-01', '2026-02-02', '2026-03-16', '2026-05-01', '2026-09-16', '2026-11-16', '2026-12-25']],
    [2030, ['2030-01-01', '2030-02-04', '2030-03-18', '2030-05-01', '2030-09-16', '2030-10-01', '2030-11-18', '2030-12-25']],
    // Six years before the reform is not a transfer.
    [2018, ['2018-01-01', '2018-02-05', '2018-03-19', '2018-05-01', '2018-09-16', '2018-11-19', '2018-12-25']],
]);

it('adds_10_business_days_over_a_holiday', function (): void {
    // Monday 14 September 2026; Wednesday 16 is a holiday and the weekends do not count.
    expect(BusinessDays::add(businessDay('2026-09-14'), 10)->toDateString())->toBe('2026-09-29')
        ->and(BusinessDays::between(businessDay('2026-09-14'), businessDay('2026-09-29')))->toBe(10);
});

it('skips weekends and holidays of every year it crosses', function (string $from, int $days, string $to): void {
    expect(BusinessDays::add(businessDay($from), $days)->toDateString())->toBe($to)
        ->and(BusinessDays::between(businessDay($from), businessDay($to)))->toBe($days);
})->with([
    'friday to monday' => ['2026-11-06', 1, '2026-11-09'],
    'over the third monday of november' => ['2026-11-13', 1, '2026-11-17'],
    'a saturday counts from monday' => ['2026-11-07', 1, '2026-11-09'],
    'over christmas' => ['2026-12-24', 2, '2026-12-29'],
    'over new year, into the next year' => ['2026-12-31', 1, '2027-01-04'],
    'nothing to add' => ['2026-11-10', 0, '2026-11-10'],
]);

it('keeps the hour of the day it adds to', function (): void {
    expect(BusinessDays::add(CarbonImmutable::parse('2026-11-10 15:30:00'), 1)->toDateTimeString())->toBe('2026-11-11 15:30:00');
});

it('counts no business day from a day to itself or backwards, nor a weekend', function (): void {
    expect(BusinessDays::between(businessDay('2026-11-10'), businessDay('2026-11-10')))->toBe(0)
        ->and(BusinessDays::between(businessDay('2026-11-12'), businessDay('2026-11-10')))->toBe(0)
        ->and(BusinessDays::between(businessDay('2026-11-06'), businessDay('2026-11-08')))->toBe(0);
});
