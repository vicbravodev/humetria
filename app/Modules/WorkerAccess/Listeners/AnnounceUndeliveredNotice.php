<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Listeners;

use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Messaging\Events\WhatsAppMessageFailed;
use App\Modules\WorkerAccess\Models\SentNotice;
use Illuminate\Support\Facades\Log;

/**
 * When the WhatsApp of a notice of the portal fails for good, for any cause, it is only logged: the module mailed the notice
 * before queuing it (decision 1), and whoever has neither mail nor WhatsApp has no other channel.
 */
final class AnnounceUndeliveredNotice
{
    public function handle(WhatsAppMessageFailed $event): void
    {
        if ($event->invitation->type !== InvitationReference::WORKER_PORTAL_NOTICE) {
            return;
        }

        $notice = SentNotice::findInAnyCompany($event->invitation->id);

        if ($notice === null) {
            return;
        }

        Log::info('worker_access.notice_undelivered', ['notice_id' => $notice->id, 'cause' => $event->cause->value]);
    }
}
