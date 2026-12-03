<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Enums;

/** What the staff wants to send: the first template, the template that resumes, free text or a file. */
enum SendKind
{
    case Start;
    case Resume;
    case Text;
    case Attachment;

    /** The template it goes out as, if it is one. */
    public function template(): ?string
    {
        return match ($this) {
            self::Start => 'demo_followup_v1',
            self::Resume => 'demo_resume_v1',
            self::Text, self::Attachment => null,
        };
    }
}
