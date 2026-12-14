<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Messaging\Contracts\ChannelPicker;
use App\Modules\Organization\Data\RosterEntry;

/** Whether an invitation reaches a person: their email, or a WhatsApp the company may send them the invitation by. */
final readonly class InvitationReach
{
    public function __construct(private ChannelPicker $channels) {}

    public function reaches(RosterEntry $person): bool
    {
        return $person->email !== null || $this->channels->route(null, $person->mobile, config()->boolean('whatsapp.templates.worker_invite_v2')) !== [];
    }
}
