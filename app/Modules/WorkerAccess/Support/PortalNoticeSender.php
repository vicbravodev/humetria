<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Billing\Contracts\WhatsAppQuota;
use App\Modules\Messaging\Contracts\ChannelPicker;
use App\Modules\Messaging\Contracts\TemplateCatalog;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Data\PortalNotice;
use App\Modules\WorkerAccess\Models\PortalCode;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * The channel of the person (ChannelPicker: the company's first one that reaches them; in the demo, every one). WhatsApp takes one
 * message of the month first. Otherwise the notice goes by mail, to whoever has an address, as it always did: the company's
 * channels choose between WhatsApp and mail, they never leave a notice of the portal without its mail. The code of the page is made
 * now, so the message finds it when it runs.
 */
final readonly class PortalNoticeSender implements PortalNotices
{
    public function __construct(private Roster $roster, private ChannelPicker $picker, private WhatsAppQuota $quota, private CurrentTenant $tenant, private TemplateCatalog $templates) {}

    public function send(PortalNotice $notice): ?string
    {
        $person = $this->roster->find($notice->employeeId);

        if ($person === null || ! $person->active) {
            return null;
        }

        $routes = $this->picker->route($person->email, $person->mobile);

        // The notices went by mail whatever the company's channels said, and still do when WhatsApp does not take them.
        if (! isset($routes['whatsapp']) || ! $this->templates->enabled($notice->template) || ! $this->quota->tryReserve(1)) {
            return $person->email;
        }

        PortalCode::for($notice->routeName);
        $sent = SentNotice::query()->create([
            'tenant_id' => $this->tenant->id(), 'employee_id' => $person->id, 'template' => $notice->template,
            'parameters' => $notice->parameters, 'route_name' => $notice->routeName, 'subject_id' => $notice->subjectId,
        ]);
        $reference = new InvitationReference(InvitationReference::WORKER_PORTAL_NOTICE, $sent->id, InvitationReference::WORKER_PORTAL_NOTICE, $sent->id, $notice->template);
        Notification::route('whatsapp', $routes['whatsapp'])->notify(new PortalNoticeMessage($reference));
        Log::info('worker_access.notice_queued', ['notice_id' => $sent->id, 'template' => $notice->template]);

        return $routes['mail'] ?? null;
    }
}
