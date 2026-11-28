<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Enums;

/** Where an onboarding file stands: collecting its documents, with one to review, or with every required one accepted. */
enum FileStatus: string
{
    case Collecting = 'collecting';
    case Review = 'review';
    case Complete = 'complete';
}
