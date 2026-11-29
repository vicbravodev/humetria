<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Contracts;

use App\Modules\Recruitment\Data\HiredCvData;

/** The CV a person of the current company was hired with, for the file of their onboarding. */
interface HiredFiles
{
    /** Their current CV as a candidate of their latest hire; null when they were never hired through recruitment or gave none. */
    public function cvFor(string $employeeId): ?HiredCvData;
}
