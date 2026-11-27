<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

use Carbon\CarbonImmutable;

/**
 * A person's new position. A null field leaves the current value; the grade changes only with both its category and level.
 */
final readonly class PositionChangeData
{
    public function __construct(
        public string $employeeId,
        public string $jobTitle,
        public ?string $jobCategory,
        public ?string $jobLevel,
        public ?string $workCenterId,
        public ?string $area,
        public CarbonImmutable $effectiveOn,
    ) {}
}
