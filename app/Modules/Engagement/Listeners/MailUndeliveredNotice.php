<?php

declare(strict_types=1);

namespace App\Modules\Engagement\Listeners;

use App\Modules\Engagement\Jobs\MailFeedbackPublished;
use App\Modules\Engagement\Jobs\SendFeedbackPublished;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;

/** A notice of the climate surveys whose WhatsApp could not be delivered goes by email to that person (rule 9 of the WhatsApp design). */
final class MailUndeliveredNotice
{
    public function handle(PortalNoticeUndelivered $event): void
    {
        match ($event->template) {
            SendFeedbackPublished::TEMPLATE => MailFeedbackPublished::dispatch($event->tenantId, $event->subjectId, $event->employeeId),
            default => null,
        };
    }
}
