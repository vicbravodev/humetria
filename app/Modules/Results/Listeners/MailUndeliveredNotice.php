<?php

declare(strict_types=1);

namespace App\Modules\Results\Listeners;

use App\Modules\Results\Jobs\SendSupportNotice;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;

/** A notice of the channeling whose WhatsApp could not be delivered goes by email (rule 9 of the WhatsApp design). */
final class MailUndeliveredNotice
{
    public function handle(PortalNoticeUndelivered $event): void
    {
        match ($event->template) {
            SendSupportNotice::TEMPLATE => SendSupportNotice::dispatch($event->tenantId, $event->subjectId, true),
            default => null,
        };
    }
}
