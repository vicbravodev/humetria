<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/**
 * What one row of the history of an application records: it came in (by applying or added by RH), a person moved it, a
 * person rejected it or brought it back, the candidate withdrew, sending an offer brought it to the offer stage, the candidate
 * accepted or declined the offer, hiring brought it to the hired stage, or its vacancy closed while it was still in process.
 * Rejecting, restoring, withdrawing, answering the offer and closing keep the stage.
 */
enum TransitionEvent: string
{
    case Applied = 'applied';
    case Moved = 'moved';
    case Rejected = 'rejected';
    case Restored = 'restored';
    case Withdrawn = 'withdrawn';
    case Offer = 'offer';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Hired = 'hired';
    case Closed = 'closed';
}
