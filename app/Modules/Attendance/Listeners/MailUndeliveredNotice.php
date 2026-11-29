<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Listeners;

use App\Modules\Attendance\Jobs\SendCorrectionAnswer;
use App\Modules\Attendance\Jobs\SendDisputeAnswer;
use App\Modules\Attendance\Jobs\SendMarkCorrected;
use App\Modules\Attendance\Jobs\SendMissingExit;
use App\Modules\Attendance\Jobs\SendWeekToConfirm;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;

/** A notice of Asistencia whose WhatsApp could not be delivered goes by email (rule 9 of the WhatsApp design). */
final class MailUndeliveredNotice
{
    public function handle(PortalNoticeUndelivered $event): void
    {
        match ($event->template) {
            SendCorrectionAnswer::TEMPLATE => SendCorrectionAnswer::dispatch($event->tenantId, $event->subjectId, true),
            SendMarkCorrected::TEMPLATE => SendMarkCorrected::dispatch($event->tenantId, $event->subjectId, true),
            SendDisputeAnswer::TEMPLATE => SendDisputeAnswer::dispatch($event->tenantId, $event->subjectId, true),
            SendMissingExit::TEMPLATE => SendMissingExit::dispatch($event->tenantId, $event->subjectId, true),
            SendWeekToConfirm::TEMPLATE => SendWeekToConfirm::dispatch($event->tenantId, $event->subjectId, true),
            default => null,
        };
    }
}
