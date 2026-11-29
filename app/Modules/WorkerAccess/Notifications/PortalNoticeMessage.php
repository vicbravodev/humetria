<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Notifications;

use App\Modules\Messaging\Contracts\TracksDelivery;
use App\Modules\Messaging\Data\InvitationReference;
use Illuminate\Notifications\Notification;

/** The WhatsApp of a notice of the portal: it names its notice and its template, and Messaging reads the rest when it sends. */
final class PortalNoticeMessage extends Notification implements TracksDelivery
{
    public function __construct(private readonly InvitationReference $reference) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['whatsapp'];
    }

    public function deliveryReference(): InvitationReference
    {
        return $this->reference;
    }
}
