<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\CompanyNoticeTopics;
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Data\NoticeTopicSetting;
use App\Modules\WorkerAccess\Actions\SaveNoticeMutes;
use App\Modules\WorkerAccess\Contracts\NoticeMutes;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use App\Modules\WorkerAccess\Http\Requests\UpdateNoticePreferencesRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Mis avisos» in the person's pages: the topics their company sends by WhatsApp, which of them they may turn off and which
 * they did. Mail always goes, so a person without a mobile reads that and sees no switch. Recruitment (candidates) and the
 * survey invitations (the company's alone) are not theirs to choose; a topic the company sends only by mail is not here.
 */
final readonly class NoticePreferencesController
{
    public function __construct(private WorkerSession $session) {}

    public function show(string $tenant, Roster $roster, CompanyNoticeTopics $topics, NoticeMutes $mutes): Response
    {
        $identity = $this->session->current() ?? abort(404);
        $mobile = $roster->find($identity->employeeId)?->mobile;
        $muted = $mutes->mutedTopics($identity->employeeId);

        return Inertia::render('worker-access/notices', [
            'slug' => $tenant,
            'company' => $identity->companyName,
            'hasMobile' => $mobile !== null,
            // Only the end of their own number, so they know which phone the messages go to.
            'mobileEnding' => $mobile === null ? null : substr($mobile, -4),
            'topics' => $mobile === null ? [] : array_values(array_map(
                fn (NoticeTopicSetting $setting): array => [
                    'topic' => $setting->topic->value,
                    'label' => $setting->topic->label(),
                    'muted' => in_array($setting->topic, $muted, true),
                    'canMute' => $setting->topic->personMayMute() && $setting->personCanMute,
                ],
                array_filter(
                    $topics->settings($identity->tenantId),
                    fn (NoticeTopicSetting $setting): bool => $setting->whatsAppEnabled && ! in_array($setting->topic, [NoticeTopic::Recruitment, NoticeTopic::SurveyInvitations], true),
                ),
            )),
        ]);
    }

    /**
     * Saves what the page offered and keeps the mutes of the topics it did not (the company sends them only by mail for now):
     * when the company turns their WhatsApp back on, the person's choice still holds.
     */
    public function update(UpdateNoticePreferencesRequest $request, SaveNoticeMutes $save, CompanyNoticeTopics $topics, NoticeMutes $mutes): RedirectResponse
    {
        $identity = $this->session->current() ?? abort(404);
        $settings = $topics->settings($identity->tenantId);
        $kept = array_filter($mutes->mutedTopics($identity->employeeId), fn (NoticeTopic $topic): bool => ! $settings[$topic->value]->whatsAppEnabled);
        $save->handle($identity->employeeId, [...$kept, ...$request->muted()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Guardamos sus avisos.']);

        return back();
    }
}
