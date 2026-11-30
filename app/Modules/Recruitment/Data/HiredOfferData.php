<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Data;

use Carbon\CarbonImmutable;

/**
 * The accepted offer of a hire, for the contract of art. 25 LFT: the position and center of its vacancy, the salary (in
 * cents, per `salaryUnit`: HOUR, DAY, WEEK, MONTH or YEAR), the first day, the contract (`indefinite`, `fixed_term`, …) with
 * its days of probation, and what else was agreed. `managementOrSpecialist` allows a probation of up to 180 days instead of
 * 30 (art. 39-A); `schedule` is the vacancy's working day as RH wrote it (fr. V), `description` its services (fr. III), and
 * `workMode` `onsite`, `hybrid` or `remote` (telework, art. 330-B), each null when the vacancy did not say it.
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
        public bool $managementOrSpecialist,
        public ?string $schedule,
        public ?string $description,
        public ?string $workMode,
    ) {}
}
