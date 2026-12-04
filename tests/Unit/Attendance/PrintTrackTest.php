<?php

declare(strict_types=1);

use App\Modules\Attendance\Data\AuthorityRow;
use App\Modules\Attendance\Support\PrintTrack;

mutates(PrintTrack::class);

/**
 * @param  list<array{string, string, string}>  $marks  type, local date, H:i
 */
function trackRow(array $marks, int $overtime = 0, int $worked = 540): AuthorityRow
{
    return new AuthorityRow('p1', 'Ana López', 'Operadora', '2027-01-25', null, null, null, 0, $worked, $worked - $overtime, $overtime, 0, 0, 'Fuerte', [], 'confirmado', '', [], marks: array_map(fn (int $i, array $m): array => ['id' => "m{$i}", 'type' => $m[0], 'date' => $m[1], 'time' => $m[2]], array_keys($marks), $marks));
}

$day = [['start', '2027-01-25', '08:00'], ['break_start', '2027-01-25', '12:00'], ['break_end', '2027-01-25', '13:00'], ['end', '2027-01-25', '18:00']];

it('shares one window of whole hours across every day, at least ten hours wide', function () use ($day): void {
    expect(PrintTrack::window([trackRow($day)]))->toBe(['from' => 420, 'to' => 1140])
        ->and(PrintTrack::window([trackRow([['start', '2027-01-25', '09:00']])]))->toBe(['from' => 480, 'to' => 1080])
        ->and(PrintTrack::window([trackRow([['start', '2027-01-25', '22:00'], ['end', '2027-01-26', '06:00']])]))->toBe(['from' => 1260, 'to' => 1860]);
});

it('draws the stretches worked and the pause between them, as percentages of the window', function () use ($day): void {
    $track = PrintTrack::of(trackRow($day), ['from' => 420, 'to' => 1140]);

    expect(array_column($track['segments'], 'kind'))->toBe(['worked', 'pause', 'worked'])
        ->and($track['segments'][0])->toBe(['kind' => 'worked', 'x' => 8.33, 'width' => 33.33])
        ->and(array_column($track['marks'], 'time'))->toBe(['08:00', '12:00', '13:00', '18:00'])
        ->and($track['said'])->toBe('Entrada 08:00, inicio de pausa 12:00, fin de pausa 13:00, salida 18:00');
});

it('cuts the overtime off the end of what was worked, across stretches', function () use ($day): void {
    $track = PrintTrack::of(trackRow($day, overtime: 360), ['from' => 420, 'to' => 1140]);

    expect(array_column($track['segments'], 'kind'))->toBe(['worked', 'overtime', 'pause', 'overtime']);
});

it('marks the overtime of a day past twelve hours as serious', function () use ($day): void {
    $track = PrintTrack::of(trackRow($day, overtime: 60, worked: 780), ['from' => 420, 'to' => 1140]);

    expect(array_column($track['segments'], 'kind'))->toContain('excess');
});

it('leaves a stretch without an end open', function (): void {
    $track = PrintTrack::of(trackRow([['start', '2027-01-25', '08:00']], worked: 0), ['from' => 420, 'to' => 1140]);

    expect(array_column($track['segments'], 'kind'))->toBe(['open']);
});

it('leaves the stretch before an end without its start open, ending at that end', function (): void {
    $track = PrintTrack::of(trackRow([['end', '2027-01-25', '15:00']], worked: 0), ['from' => 420, 'to' => 1140]);

    expect($track['segments'])->toBe([['kind' => 'open', 'x' => 60.67, 'width' => 6.0]]);
});

it('pairs the marks by what they are when the start is missing: the break is a pause, then work', function (): void {
    $track = PrintTrack::of(trackRow([['break_start', '2027-01-25', '12:00'], ['break_end', '2027-01-25', '13:00'], ['end', '2027-01-25', '18:00']], worked: 300), ['from' => 420, 'to' => 1140]);

    expect(array_column($track['segments'], 'kind'))->toBe(['open', 'pause', 'worked']);
});

it('counts the time between an end and the next start as out, not worked', function (): void {
    $track = PrintTrack::of(trackRow([['start', '2027-01-25', '08:00'], ['end', '2027-01-25', '12:00'], ['start', '2027-01-25', '13:00'], ['end', '2027-01-25', '17:00']], worked: 480), ['from' => 420, 'to' => 1140]);

    expect(array_column($track['segments'], 'kind'))->toBe(['worked', 'pause', 'worked']);
});

it('gives each mark the shape of how it was made, and the next day past midnight', function (): void {
    $track = PrintTrack::of(trackRow([['start', '2027-01-25', '22:00'], ['end', '2027-01-26', '06:00']]), ['from' => 1260, 'to' => 1860], ['m0' => 'offline', 'm1' => 'correction']);

    expect(array_column($track['marks'], 'kind'))->toBe(['offline', 'correction'])
        ->and($track['marks'][1]['x'])->toBe(90.0);
});

it('puts a tick every two hours', function (): void {
    expect(array_column(PrintTrack::ticks(['from' => 420, 'to' => 1140]), 'label'))->toBe(['07', '09', '11', '13', '15', '17', '19']);
});
