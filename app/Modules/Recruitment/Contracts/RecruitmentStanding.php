<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Contracts;

use App\Modules\Recruitment\Data\RecruitmentStandingData;

/** Where the current company stands with its recruitment: counts only, never a candidate, a CV nor an answer. */
interface RecruitmentStanding
{
    public function current(): RecruitmentStandingData;
}
