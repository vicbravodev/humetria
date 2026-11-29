<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Enums;

/**
 * Where an onboarding file stands: collecting its documents, with one to review, or with every required one accepted; or
 * cancelled, because the person left while it was still open (nobody can finish it). Complete and cancelled are the end.
 */
enum FileStatus: string
{
    case Collecting = 'collecting';
    case Review = 'review';
    case Complete = 'complete';
    case Cancelled = 'cancelled';

    /** The states of a file in progress: the person still hands in documents, RH still reviews them. */
    public const array OPEN = [self::Collecting, self::Review];

    public function open(): bool
    {
        return in_array($this, self::OPEN, true);
    }
}
