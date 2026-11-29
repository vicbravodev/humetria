<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Organization\Data\NewcomerEntry;
use App\Modules\Recruitment\Contracts\HiredOffers;
use Carbon\CarbonImmutable;

/**
 * The first day of a file, as its contract dates it: the one of the offer the person accepted, else the day they joined.
 * Whether it already came, on the company's clock, and whether it is a change of position: someone who worked here before
 * the offer's first day.
 */
final readonly class FirstDay
{
    public function __construct(private HiredOffers $offers) {}

    /**
     * @return array{startsOn: string|null, started: bool, move: bool}
     */
    public function of(string $employeeId, ?NewcomerEntry $person): array
    {
        $offer = $this->offers->forEmployee($employeeId)?->startOn;
        $day = $offer ?? $person?->hiredOn;
        $today = CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString();

        return [
            'startsOn' => $day?->toDateString(),
            'started' => $day !== null && $day->toDateString() <= $today,
            'move' => $offer !== null && $person?->hiredOn !== null && $person->hiredOn->lessThan($offer),
        ];
    }
}
