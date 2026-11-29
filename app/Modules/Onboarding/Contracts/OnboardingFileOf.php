<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Contracts;

/** The onboarding file of a person of the current company, for a way to it from another module: only its id. */
interface OnboardingFileOf
{
    /** Their latest file that was not cancelled; null when they have none. */
    public function employee(string $employeeId): ?string;
}
