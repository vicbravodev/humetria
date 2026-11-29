<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use Carbon\CarbonImmutable;

/** When an interview is, in UTC, and where: a place, a link, or both. */
final readonly class InterviewSlot
{
    public function __construct(
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public ?string $location,
        public ?string $meetingUrl,
    ) {}
}
