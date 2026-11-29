<?php

declare(strict_types=1);

namespace App\Modules\Seating\Listeners;

use App\Modules\Seating\Jobs\SendRisksToConfirm;
use App\Modules\Seating\Jobs\SendStandingQuestions;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;

/** A notice of Ley Silla whose WhatsApp could not be delivered goes by email (rule 9 of the WhatsApp design). */
final class MailUndeliveredNotice
{
    public function handle(PortalNoticeUndelivered $event): void
    {
        match ($event->template) {
            SendRisksToConfirm::TEMPLATE => SendRisksToConfirm::dispatch($event->tenantId, $event->employeeId, true),
            SendStandingQuestions::TEMPLATE => SendStandingQuestions::dispatch($event->tenantId, $event->employeeId, true),
            default => null,
        };
    }
}
