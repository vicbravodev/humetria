<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Listeners;

use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Messaging\Events\WhatsAppMessageFailed;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use App\Modules\WorkerAccess\Models\SentNotice;
use Illuminate\Support\Facades\Log;

/**
 * When the WhatsApp of a notice of the portal fails for good, for any cause, asks the module that sent it for the mail: unlike an
 * invitation, nobody in RH sees a notice that did not arrive or sends it again, and a paused message is never sent later. The demo
 * already mailed it with the WhatsApp (ChannelPicker writes by both there), so it is asked for nothing.
 */
final class AnnounceUndeliveredNotice
{
    public function handle(WhatsAppMessageFailed $event): void
    {
        if ($event->invitation->type !== InvitationReference::WORKER_PORTAL_NOTICE || resolve(DemoCompanies::class)->isDemo($event->tenantId)) {
            return;
        }

        $notice = SentNotice::findInAnyCompany($event->invitation->id);

        if ($notice === null) {
            return;
        }

        event(new PortalNoticeUndelivered($notice->tenant_id, $notice->template, $notice->subject_id, $notice->employee_id));
        Log::info('worker_access.notice_undelivered', ['notice_id' => $notice->id, 'cause' => $event->cause->value]);
    }
}
