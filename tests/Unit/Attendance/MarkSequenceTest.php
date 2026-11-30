<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Support\MarkSequence;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

mutates(MarkSequence::class);

function seqAt(string $time): CarbonImmutable
{
    return CarbonImmutable::parse($time, 'UTC');
}

it('follows MarkType::allowedAfter while the day opened less than 16 hours before', function (?MarkType $last, array $allowed): void {
    expect(MarkSequence::allowed($last, $last === null || $last === MarkType::End ? null : seqAt('2027-01-04 08:00'), seqAt('2027-01-04 23:59:59')))->toBe($allowed);
})->with([
    'nothing yet' => [null, [MarkType::Start]],
    'after an end' => [MarkType::End, [MarkType::Start]],
    'working' => [MarkType::Start, [MarkType::BreakStart, MarkType::End]],
    'on a break' => [MarkType::BreakStart, [MarkType::BreakEnd, MarkType::End]],
]);

it('offers only a new start once the day opened 16 hours before or more, its end forgotten', function (MarkType $last): void {
    expect(MarkSequence::allowed($last, seqAt('2027-01-04 08:00'), seqAt('2027-01-05 00:00')))->toBe([MarkType::Start])
        ->and(MarkSequence::allowed($last, seqAt('2027-01-04 08:00'), seqAt('2027-01-05 08:00')))->toBe([MarkType::Start]);
})->with([MarkType::Start, MarkType::BreakStart, MarkType::BreakEnd]);

it('reads the hours from config/attendance.php', function (): void {
    config(['attendance.punch.forgotten_end_hours' => 20]);

    expect(MarkSequence::allowed(MarkType::Start, seqAt('2027-01-04 08:00'), seqAt('2027-01-05 03:59:59')))->toBe([MarkType::BreakStart, MarkType::End])
        ->and(MarkSequence::allowed(MarkType::Start, seqAt('2027-01-04 08:00'), seqAt('2027-01-05 04:00')))->toBe([MarkType::Start]);
});

it('tells whether marks follow one another, each at its time', function (array $marks, bool $follows): void {
    expect(MarkSequence::follows(array_map(fn (array $mark): array => [$mark[0], seqAt($mark[1])], $marks)))->toBe($follows);
})->with([
    'none' => [[], true],
    'a day' => [[[MarkType::Start, '2027-01-04 08:00'], [MarkType::BreakStart, '2027-01-04 12:00'], [MarkType::BreakEnd, '2027-01-04 13:00'], [MarkType::End, '2027-01-04 17:00']], true],
    'a start 16 h after a forgotten one' => [[[MarkType::Start, '2027-01-04 08:00'], [MarkType::Start, '2027-01-05 00:00'], [MarkType::End, '2027-01-05 08:00']], true],
    'a start a second too soon' => [[[MarkType::Start, '2027-01-04 08:00'], [MarkType::Start, '2027-01-04 23:59:59']], false],
    'the end of a forgotten day' => [[[MarkType::Start, '2027-01-04 08:00'], [MarkType::End, '2027-01-05 08:00']], false],
    'an end first' => [[[MarkType::End, '2027-01-04 08:00']], false],
    // The day counts from its last start: a new one 16 h after the first, but not after the second, leaves it open.
    'from the last start' => [[[MarkType::Start, '2027-01-04 08:00'], [MarkType::Start, '2027-01-05 00:00'], [MarkType::Start, '2027-01-05 10:00']], false],
]);

it('lets a correction close a real day of 16 hours or more, and still start a new one after it (criterio 2.3: what passes a limit is recorded)', function (array $marks, bool $follows): void {
    expect(MarkSequence::follows(array_map(fn (array $mark): array => [$mark[0], seqAt($mark[1])], $marks), correcting: true))->toBe($follows);
})->with([
    'the end of a shift of 24 hours' => [[[MarkType::Start, '2027-01-04 08:00'], [MarkType::End, '2027-01-05 08:00']], true],
    'a break 17 hours in' => [[[MarkType::Start, '2027-01-04 08:00'], [MarkType::BreakStart, '2027-01-05 01:00'], [MarkType::BreakEnd, '2027-01-05 01:30']], true],
    'a start after a forgotten end' => [[[MarkType::Start, '2027-01-04 08:00'], [MarkType::Start, '2027-01-05 00:00']], true],
    'a start too soon' => [[[MarkType::Start, '2027-01-04 08:00'], [MarkType::Start, '2027-01-04 23:59:59']], false],
    'an end first' => [[[MarkType::End, '2027-01-04 08:00']], false],
]);
