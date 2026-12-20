<?php

declare(strict_types=1);

use App\Modules\Attendance\Support\ImplementationCalendar;

mutates(ImplementationCalendar::class);

it('gives each size of company the day its electronic record is due (Disposiciones de la STPS, Transitorio Segundo)', function (int $people, ?string $due): void {
    expect(ImplementationCalendar::dueFor($people))->toBe($due);
})->with([
    'a large company, from 251 people' => [251, '2027-05-01'],
    'a very large one' => [4000, '2027-05-01'],
    'a medium one, up to 250' => [250, '2029-01-01'],
    'a medium one, from 51' => [51, '2029-01-01'],
    'a small one, up to 50' => [50, '2030-01-01'],
    'a small one, from 11' => [11, '2030-01-01'],
    'a micro company, up to 10: the calendar gives it no day (Quinta I)' => [10, null],
    'nobody yet' => [0, null],
]);
