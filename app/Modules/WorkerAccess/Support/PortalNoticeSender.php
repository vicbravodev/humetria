<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Billing\Contracts\WhatsAppQuota;
use App\Modules\Messaging\Contracts\ChannelPicker;
use App\Modules\Messaging\Contracts\TemplateCatalog;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\CompanyNoticeTopics;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Data\NoticeTopicSetting;
use App\Modules\WorkerAccess\Contracts\NoticeMutes;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Data\PortalNotice;
use App\Modules\WorkerAccess\Models\PortalCode;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * The WhatsApp of a notice, apart from its mail, which the module always sends. In order, the first rule that fails is the
 * reason it does not go: the person is active; the template is enabled; ChannelPicker reaches their mobile by WhatsApp with the
 * topic on (the company's order of channels does not matter: the mail never goes through here); a person who may mute the topic
 * did not; the same notice did not go to them in the last 15 minutes (the jobs with and without mail wait apart); and one message fits under the 80 % of the month. The code of the page is made now, so the message finds it.
 * The company's topics are read once per company and kept for the request or the job (it is bound scoped, like ChannelRules),
 * because a send to a whole center asks for every person.
 */
final class PortalNoticeSender implements PortalNotices
{
    /** Minutes in which the same notice to the same person does not go twice by WhatsApp. */
    private const int DUPLICATE_MINUTES = 15;

    /** @var array<string, array<string, NoticeTopicSetting>> */
    private array $settings = [];

    public function __construct(
        private readonly Roster $roster,
        private readonly ChannelPicker $picker,
        private readonly WhatsAppQuota $quota,
        private readonly CurrentTenant $tenant,
        private readonly TemplateCatalog $templates,
        private readonly CompanyNoticeTopics $topics,
        private readonly NoticeMutes $mutes,
    ) {}

    public function send(PortalNotice $notice): void
    {
        $person = $this->roster->find($notice->employeeId);
        $reach = $person === null || ! $person->active ? 'inactive' : $this->reach($person->id, $person->mobile, $notice->template);

        if (is_array($reach) && $this->sentLately($notice)) {
            $reach = 'duplicate';
        }

        if (is_array($reach) && ! $this->quota->tryReserve(1, WhatsAppQuota::NOTICE_PERCENT)) {
            $reach = 'quota';
        }

        if (! is_array($reach) || $person === null) {
            Log::info('worker_access.notice_whatsapp_skipped', ['template' => $notice->template, 'reason' => $reach]);

            return;
        }

        PortalCode::for($notice->routeName);
        $sent = SentNotice::query()->create([
            'tenant_id' => $this->tenant->id(), 'employee_id' => $person->id, 'template' => $notice->template,
            'parameters' => $notice->parameters, 'route_name' => $notice->routeName, 'subject_id' => $notice->subjectId,
        ]);
        $reference = new InvitationReference(InvitationReference::WORKER_PORTAL_NOTICE, $sent->id, InvitationReference::WORKER_PORTAL_NOTICE, $sent->id, $notice->template);
        Notification::route('whatsapp', $reach['whatsapp'])->notify(new PortalNoticeMessage($reference));
        Log::info('worker_access.notice_queued', ['notice_id' => $sent->id, 'template' => $notice->template]);
    }

    public function reachesByWhatsApp(string $employeeId, ?string $mobile, string $template): bool
    {
        // The person is looked up last: where the company does not write by WhatsApp it costs no query.
        return is_array($this->reach($employeeId, $mobile, $template)) && $this->roster->find($employeeId)?->active === true;
    }

    /**
     * The same notice already went in the last minutes: a job without mail (`:nomail`) and one with mail, queued apart, would
     * otherwise send (and bill) its WhatsApp twice.
     */
    private function sentLately(PortalNotice $notice): bool
    {
        return SentNotice::query()->where('employee_id', $notice->employeeId)->where('template', $notice->template)
            ->where('subject_id', $notice->subjectId)->where('created_at', '>', CarbonImmutable::now()->subMinutes(self::DUPLICATE_MINUTES))->exists();
    }

    /**
     * The WhatsApp route of the notice, the quota aside, or why it may not go.
     *
     * @return array{whatsapp: string}|string
     */
    private function reach(string $employeeId, ?string $mobile, string $template): array|string
    {
        $notice = $this->templates->notice($template);

        if (! $notice->enabled) {
            return 'template_disabled';
        }

        $to = $this->picker->route(null, $mobile, true, $notice->topic)['whatsapp'] ?? null;

        if ($to === null) {
            return 'closed';
        }

        $mutable = ! $notice->mandatory && ($this->settings[$this->tenant->id()] ??= $this->topics->settings($this->tenant->id()))[$notice->topic->value]->personCanMute;

        return $mutable && in_array($notice->topic, $this->mutes->mutedTopics($employeeId), true) ? 'muted' : ['whatsapp' => $to];
    }
}
