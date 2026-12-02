<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Actions\RecordAudit;
use App\Modules\Tenancy\Contracts\CompanyNoticeTopics;
use App\Modules\Tenancy\Data\NoticeTopicSetting;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantNoticeTopic;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Saves the company's "Avisos": per topic, whether it goes by WhatsApp and whether the person may mute it. A topic the person
 * may not mute (NoticeTopic::personMayMute) is never left mutable. Only the topics that changed are written and audited.
 */
final readonly class SaveNoticeTopics
{
    public function __construct(private RecordAudit $audit, private CompanyNoticeTopics $topics) {}

    /**
     * @param  list<NoticeTopicSetting>  $settings
     */
    public function handle(string $tenantId, array $settings, ?int $userId): void
    {
        $current = $this->topics->settings($tenantId);
        $changed = [];

        foreach ($settings as $setting) {
            $personCanMute = $setting->personCanMute && $setting->topic->personMayMute();
            $before = $current[$setting->topic->value];

            if ($before->whatsAppEnabled !== $setting->whatsAppEnabled || $before->personCanMute !== $personCanMute) {
                $changed[$setting->topic->value] = ['whatsapp' => $setting->whatsAppEnabled, 'person_can_mute' => $personCanMute];
            }
        }

        if ($changed !== []) {
            DB::transaction(function () use ($tenantId, $changed): void {
                foreach ($changed as $topic => $values) {
                    TenantNoticeTopic::query()->withoutGlobalScope('tenant')->updateOrCreate(
                        ['tenant_id' => $tenantId, 'topic' => $topic],
                        ['whatsapp_enabled' => $values['whatsapp'], 'person_can_mute' => $values['person_can_mute']],
                    );
                }

                $this->audit->handle('tenancy.notice_topics_saved', Tenant::query()->findOrFail($tenantId), $changed);
            });
        }

        Log::info('tenancy.notice_topics_saved', ['changed' => count($changed)]);
    }
}
