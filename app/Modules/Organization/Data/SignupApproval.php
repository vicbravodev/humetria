<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

use App\Modules\Organization\Enums\Gender;
use Carbon\CarbonImmutable;

/**
 * What RH completes to approve a signup request: the person's name, contact and center come from the request itself.
 *
 * @param  string  $area  The area's name: one the company does not have yet is created.
 */
final readonly class SignupApproval
{
    public function __construct(
        public string $area,
        public string $jobTitle,
        public Gender $gender,
        public ?string $managerId = null,
        public ?string $employeeNumber = null,
        public ?CarbonImmutable $hiredOn = null,
    ) {}
}
