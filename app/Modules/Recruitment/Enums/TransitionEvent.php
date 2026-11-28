<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/**
 * What one row of the history of an application records: it came in (by applying or added by RH), a person moved it, a
 * person rejected it or brought it back, the candidate withdrew, or sending an offer brought it to the offer stage.
 * Rejecting, restoring and withdrawing may keep the stage.
 */
enum TransitionEvent: string
{
    case Applied = 'applied';
    case Moved = 'moved';
    case Rejected = 'rejected';
    case Restored = 'restored';
    case Withdrawn = 'withdrawn';
    case Offer = 'offer';
}
