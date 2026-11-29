<?php

declare(strict_types=1);

namespace App\Modules\Campaigns\Enums;

/**
 * Which email carries a person's survey link: the first one of an evaluation, a reminder to whoever already got a
 * link, the request for Guía I after a traumatic event (first or again, it says the same), or the Ley Silla survey (the
 * same each time).
 */
enum SurveyEmail: string
{
    case Invitation = 'invitation';
    case Reminder = 'reminder';
    case Trauma = 'trauma';
    case Seating = 'seating';

    /** The WhatsApp template of each one, as registered in Messaging. */
    public function whatsAppTemplate(): string
    {
        return match ($this) {
            self::Invitation => 'survey_invite_v1',
            self::Reminder => 'survey_reminder_v1',
            self::Trauma => 'trauma_invite_v1',
            self::Seating => 'seating_invite_v2',
        };
    }
}
