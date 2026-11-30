<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Contracts;

use App\Modules\Recruitment\Data\HiredOfferData;

/** What a person of the current company was hired with: the offer they accepted, for their contract (Onboarding). */
interface HiredOffers
{
    /** The offer of their latest hire; null when they were never hired through recruitment. */
    public function forEmployee(string $employeeId): ?HiredOfferData;
}
