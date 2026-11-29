<?php

declare(strict_types=1);

namespace App\Modules\Telework\Listeners;

use App\Modules\Telework\Jobs\SendNoticeAnswer;
use App\Modules\Telework\Jobs\SendPortalInvitation;
use App\Modules\Telework\Jobs\SendPortalReminder;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;

/** A notice of telework whose WhatsApp could not be delivered goes by email (rule 9 of the WhatsApp design). */
final class MailUndeliveredNotice
{
    public function handle(PortalNoticeUndelivered $event): void
    {
        match ($event->template) {
            SendPortalInvitation::TEMPLATE => SendPortalInvitation::dispatch($event->tenantId, $event->employeeId, true),
            SendPortalReminder::TEMPLATE => SendPortalReminder::dispatch($event->tenantId, $event->employeeId, null, true),
            SendNoticeAnswer::TEMPLATE => SendNoticeAnswer::dispatch($event->tenantId, $event->subjectId, true),
            default => null,
        };
    }
}
