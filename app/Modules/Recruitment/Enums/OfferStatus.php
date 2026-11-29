<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** Where an offer stands; a new version supersedes the one before. */
enum OfferStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';
    case Superseded = 'superseded';
}
