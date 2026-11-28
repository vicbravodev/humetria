<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Enums;

/** A document of a file: still to hand in, handed in and waiting for RH, accepted, or rejected with its reason. */
enum DocumentStatus: string
{
    case Pending = 'pending';
    case Uploaded = 'uploaded';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
}
