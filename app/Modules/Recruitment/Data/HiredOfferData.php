<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Data;

use Carbon\CarbonImmutable;

/**
 * The accepted offer of a hire: the position and center of its vacancy, the salary (in cents, per `salaryUnit`: HOUR, DAY,
 * WEEK, MONTH or YEAR), the first day, the contract (`indefinite`, `fixed_term`, …) with its days of probation, and what else
 * was agreed.
 */
final readonly class HiredOfferData
{
    public function __construct(
        public string $jobTitle,
        public string $workCenterId,
        public int $salaryCents,
        public string $salaryUnit,
        public CarbonImmutable $startOn,
        public string $contractType,
        public int $probationDays,
        public ?string $conditions,
    ) {}
}
