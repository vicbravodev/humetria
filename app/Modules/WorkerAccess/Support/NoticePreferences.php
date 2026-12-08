<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\CompanyNoticeTopics;
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Data\NoticeTopicSetting;
use App\Modules\WorkerAccess\Actions\SaveNoticeMutes;
use App\Modules\WorkerAccess\Contracts\NoticeMutes;
use App\Modules\WorkerAccess\Data\WorkerIdentity;

/**
 * «Mis avisos», for the portal (NoticePreferencesController) and the app (Api\NoticesController): the topics the person's
 * company sends by WhatsApp, which of them they may turn off and which they did. Mail always goes, so a person without a mobile
 * reads that and sees no switch. Recruitment (candidates) and the survey invitations (the company's alone) are not theirs to
 * choose; a topic the company sends only by mail is not here.
 */
final readonly class NoticePreferences
{
    public function __construct(private Roster $roster, private CompanyNoticeTopics $topics, private NoticeMutes $mutes, private SaveNoticeMutes $save) {}

    /**
     * Only the end of their own number, so they know which phone the messages go to.
     *
     * @return array{mobileEnding: string|null, topics: list<array{topic: string, label: string, muted: bool, canMute: bool}>}
     */
    public function of(WorkerIdentity $identity): array
    {
        $mobile = $this->roster->find($identity->employeeId)?->mobile;
        $muted = $this->mutes->mutedTopics($identity->employeeId);

        return [
            'mobileEnding' => $mobile === null ? null : substr($mobile, -4),
            'topics' => $mobile === null ? [] : array_values(array_map(
                fn (NoticeTopicSetting $setting): array => [
                    'topic' => $setting->topic->value,
                    'label' => $setting->topic->label(),
                    'muted' => in_array($setting->topic, $muted, true),
                    'canMute' => $setting->topic->personMayMute() && $setting->personCanMute,
                ],
                array_filter(
                    $this->topics->settings($identity->tenantId),
                    fn (NoticeTopicSetting $setting): bool => $setting->whatsAppEnabled && ! in_array($setting->topic, [NoticeTopic::Recruitment, NoticeTopic::SurveyInvitations], true),
                ),
            )),
        ];
    }

    /**
     * Saves what was offered and keeps the mutes of the topics that were not (the company sends them only by mail for now):
     * when the company turns their WhatsApp back on, the person's choice still holds.
     *
     * @param  list<NoticeTopic>  $muted
     */
    public function save(WorkerIdentity $identity, array $muted): void
    {
        $settings = $this->topics->settings($identity->tenantId);
        $kept = array_filter($this->mutes->mutedTopics($identity->employeeId), fn (NoticeTopic $topic): bool => ! $settings[$topic->value]->whatsAppEnabled);
        $this->save->handle($identity->employeeId, [...$kept, ...$muted]);
    }
}
