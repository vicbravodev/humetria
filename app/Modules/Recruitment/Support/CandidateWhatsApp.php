<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Billing\Contracts\WhatsAppQuota;
use App\Modules\Messaging\Contracts\ChannelPicker;
use App\Modules\Messaging\Contracts\TemplateCatalog;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\SentCandidateNotice;
use App\Modules\Recruitment\Notifications\CandidateNoticeMessage;
use App\Modules\Tenancy\Data\NoticeTopic;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * The WhatsApp of a notice to a candidate, apart from its mail, which the module always sends. In order, the first rule that
 * fails is the reason it does not go: the candidate accepted it for their number and is not blocked (C-06); the template is
 * enabled; ChannelPicker reaches the mobile by WhatsApp with Recruitment on; and one message fits under the 80 % of the month.
 */
final readonly class CandidateWhatsApp
{
    public function __construct(
        private ChannelPicker $picker,
        private WhatsAppQuota $quota,
        private TemplateCatalog $templates,
    ) {}

    /** @param  list<string>  $parameters */
    public function send(Candidate $candidate, string $template, array $parameters): void
    {
        $reach = $this->reach($candidate, $template);

        if (is_array($reach) && ! $this->quota->tryReserve(1, WhatsAppQuota::NOTICE_PERCENT)) {
            $reach = 'quota';
        }

        if (! is_array($reach)) {
            Log::info('recruitment.candidate_whatsapp_skipped', ['candidate_id' => $candidate->id, 'template' => $template, 'reason' => $reach]);

            return;
        }

        $notice = SentCandidateNotice::query()->create(['tenant_id' => $candidate->tenant_id, 'candidate_id' => $candidate->id, 'template' => $template, 'parameters' => $parameters]);
        $reference = new InvitationReference(InvitationReference::CANDIDATE_NOTICE, $notice->id, InvitationReference::CANDIDATE_NOTICE, $notice->id, $template);
        Notification::route('whatsapp', $reach['whatsapp'])->notify(new CandidateNoticeMessage($reference));
        Log::info('recruitment.candidate_whatsapp_queued', ['notice_id' => $notice->id, 'template' => $template]);
    }

    /**
     * The WhatsApp route of the notice, the quota aside, or why it may not go.
     *
     * @return array{whatsapp: string}|string
     */
    private function reach(Candidate $candidate, string $template): array|string
    {
        if (! $candidate->reachableByWhatsApp()) {
            return 'no_consent';
        }

        if (! $this->templates->enabled($template)) {
            return 'template_disabled';
        }

        $to = $this->picker->route(null, $candidate->mobile, true, NoticeTopic::Recruitment)['whatsapp'] ?? null;

        return $to === null ? 'closed' : ['whatsapp' => $to];
    }
}
