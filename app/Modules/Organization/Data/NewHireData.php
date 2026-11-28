<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

use Carbon\CarbonImmutable;

/**
 * A person the company hires. The company never comes from here: it is the current one.
 */
final readonly class NewHireData
{
    /**
     * @param  string|null  $mobile  E.164 (`+525512345678`): a plus, the country code and the number.
     * @param  string|null  $area  The area's name: an area the company does not have yet is created.
     * @param  string|null  $jobCategory  With the level, a job grade of the pay scale: one the company does not have yet is created.
     * @param  string|null  $managerId  Their direct manager, an active person of the company.
     * @param  string|null  $rehireEmployeeId  Someone of the company who left and comes back as this hire, found by who they
     *                                         are and not by email (their record may have another email, or none).
     */
    public function __construct(
        public string $name,
        public string $email,
        public ?string $mobile,
        public string $workCenterId,
        public ?string $area,
        public string $jobTitle,
        public ?string $jobCategory,
        public ?string $jobLevel,
        public CarbonImmutable $hiredOn,
        public ?string $managerId,
        public ?string $rehireEmployeeId = null,
    ) {}
}
