<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Notifications;

use App\Modules\Billing\Contracts\MailBag;
use App\Modules\Messaging\Contracts\TracksDelivery;
use App\Modules\Messaging\Data\InvitationReference;
use Illuminate\Notifications\Notification;

/** The WhatsApp of a notice to a candidate: it names its notice and its template, and Messaging reads the rest when it sends. */
final class CandidateNoticeMessage extends Notification implements MailBag, TracksDelivery
{
    public function __construct(private readonly InvitationReference $reference) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['whatsapp'];
    }

    /** It never goes by mail (the module writes its own), so it never counts against the mail of campaigns. */
    public function mailBag(): string
    {
        return MailBag::ESSENTIAL;
    }

    public function deliveryReference(): InvitationReference
    {
        return $this->reference;
    }
}
