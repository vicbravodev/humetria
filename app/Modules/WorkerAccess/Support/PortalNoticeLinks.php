<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Messaging\Contracts\InvitationLinks;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Messaging\Data\WhatsAppInvitation;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\WorkerAccess\Models\PortalCode;
use App\Modules\WorkerAccess\Models\SentNotice;

/**
 * What the WhatsApp job needs to send a notice of the portal, read when it runs: the person's mobile, the template and its words,
 * and the code of the page for the button (`m/{code}`). Null when the notice is gone or the person left or lost their mobile.
 */
final readonly class PortalNoticeLinks implements InvitationLinks
{
    public function __construct(private Roster $roster) {}

    public function type(): string
    {
        return InvitationReference::WORKER_PORTAL_NOTICE;
    }

    public function whatsApp(string $invitationId): ?WhatsAppInvitation
    {
        $notice = SentNotice::query()->find($invitationId);
        $person = $notice === null ? null : $this->roster->find($notice->employee_id);

        if ($notice === null || $person === null || ! $person->active || $person->mobile === null) {
            return null;
        }

        return new WhatsAppInvitation($person->mobile, $notice->template, $notice->parameters, PortalCode::for($notice->route_name));
    }
}
