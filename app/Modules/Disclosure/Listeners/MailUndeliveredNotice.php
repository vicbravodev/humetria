<?php

declare(strict_types=1);

namespace App\Modules\Disclosure\Listeners;

use App\Modules\Disclosure\Jobs\SendPolicyReminder;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;

/** A notice of the policy whose WhatsApp could not be delivered goes by email (rule 9 of the WhatsApp design). */
final class MailUndeliveredNotice
{
    public function handle(PortalNoticeUndelivered $event): void
    {
        match ($event->template) {
            SendPolicyReminder::TEMPLATE => SendPolicyReminder::dispatch($event->tenantId, $event->employeeId, true),
            default => null,
        };
    }
}
