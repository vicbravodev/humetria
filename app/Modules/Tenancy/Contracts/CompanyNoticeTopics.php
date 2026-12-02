<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Contracts;

use App\Modules\Tenancy\Data\NoticeTopicSetting;

/**
 * What a company decided per notice topic. Without a row a topic goes by WhatsApp and the person may mute it when the topic
 * allows it. It serves any company by id, not only the current one, for jobs.
 */
interface CompanyNoticeTopics
{
    /**
     * Every topic, keyed by its value, in the order of NoticeTopic.
     *
     * @return array<string, NoticeTopicSetting>
     */
    public function settings(string $tenantId): array;
}
