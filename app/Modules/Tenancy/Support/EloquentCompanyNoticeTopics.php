<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Contracts\CompanyNoticeTopics;
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Data\NoticeTopicSetting;
use App\Modules\Tenancy\Models\TenantNoticeTopic;

final class EloquentCompanyNoticeTopics implements CompanyNoticeTopics
{
    public function settings(string $tenantId): array
    {
        $rows = TenantNoticeTopic::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->get()->keyBy(fn (TenantNoticeTopic $row): string => $row->topic->value);

        $settings = [];

        foreach (NoticeTopic::cases() as $topic) {
            $row = $rows->get($topic->value);
            $settings[$topic->value] = new NoticeTopicSetting($topic, $row->whatsapp_enabled ?? true, $row->person_can_mute ?? $topic->personMayMute());
        }

        return $settings;
    }
}
