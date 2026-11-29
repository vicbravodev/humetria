<?php

declare(strict_types=1);

namespace App\Modules\Leave\Listeners;

use App\Modules\Leave\Jobs\RequestDecided;
use App\Modules\Leave\Jobs\RequestToDecide;
use App\Modules\Leave\Jobs\SendDaysExpiring;
use App\Modules\Leave\Jobs\SendDaysGranted;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;

/** A notice of vacations whose WhatsApp could not be delivered goes by email (rule 9 of the WhatsApp design). */
final class MailUndeliveredNotice
{
    public function handle(PortalNoticeUndelivered $event): void
    {
        match ($event->template) {
            RequestDecided::TEMPLATE => RequestDecided::dispatch($event->tenantId, $event->subjectId, true),
            RequestToDecide::TEMPLATE => RequestToDecide::dispatch($event->tenantId, $event->subjectId, $event->employeeId, true),
            SendDaysGranted::TEMPLATE => SendDaysGranted::dispatch($event->tenantId, $event->subjectId, true),
            SendDaysExpiring::TEMPLATE => SendDaysExpiring::dispatch($event->tenantId, $event->subjectId, true),
            default => null,
        };
    }
}
