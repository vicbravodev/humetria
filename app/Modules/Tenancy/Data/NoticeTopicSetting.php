<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Data;

/** What a company decided for one notice topic: whether it goes by WhatsApp and whether the person may mute it. */
final readonly class NoticeTopicSetting
{
    public function __construct(public NoticeTopic $topic, public bool $whatsAppEnabled, public bool $personCanMute) {}
}
