<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Data;

use App\Modules\Tenancy\Data\NoticeTopic;

/** A notice template as other modules see it: its topic, whether the person may not mute it, and whether it may go out. */
final readonly class NoticeTemplate
{
    public function __construct(
        public string $key,
        public NoticeTopic $topic,
        public bool $mandatory,
        public bool $enabled,
    ) {}
}
