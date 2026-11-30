<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use Carbon\CarbonImmutable;

/** What the metrics count: one center or all, one area of the vacancies or all, and the instants of the period, in UTC. */
final readonly class MetricsFilter
{
    public function __construct(
        public ?string $workCenterId,
        public ?string $area,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
    ) {}
}
