<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Enums;

/**
 * What a send of an application's links tells: the invitation, a reminder, or that the last day moved later. Whoever was never
 * sent a link gets the invitation whatever was asked; whoever already was, the other two, always with the same link.
 */
enum SurveyMessage: string
{
    case Invitation = 'invitation';
    case Reminder = 'reminder';
    case Extended = 'extended';

    /** What a person gets out of this send: the invitation when nothing reached them before, a reminder for a repeated invitation. */
    public function for(bool $invited): self
    {
        return match (true) {
            ! $invited => self::Invitation,
            $this === self::Invitation => self::Reminder,
            default => $this,
        };
    }

    /** Its WhatsApp template, as registered in Messaging; null for the invitation, which takes the one of its type. */
    public function template(SurveyMode $mode): ?string
    {
        return match ($this) {
            self::Invitation => null,
            self::Reminder => "custom_survey_reminder_{$mode->value}_v1",
            self::Extended => 'custom_survey_extended_v1',
        };
    }
}
