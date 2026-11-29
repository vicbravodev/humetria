<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Contracts;

use App\Modules\Onboarding\Data\OnboardingStandingData;

/** Where the current company's onboardings stand, by their counts: never a person nor a document. */
interface OnboardingStanding
{
    public function current(): OnboardingStandingData;
}
