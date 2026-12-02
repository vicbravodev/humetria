<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Support;

use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Enums\SendKind;
use App\Modules\Conversations\Enums\SendRefusal;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Demos\Data\DemoLead;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use Illuminate\Support\Carbon;

/**
 * Whether a message may go out now, and why not. Nothing goes out while WhatsApp is paused, to a closed conversation or to a
 * phone that opted out; a template only once Meta approved it; free text and files only inside the 24-hour window. Resuming
 * waits for the window to close and for 72 hours after the last template, and stops after two resumes without an answer.
 */
final readonly class SendRules
{
    /** Resumes the person may get without answering. */
    public const int MAX_RESUMES = 2;

    /** Hours between one template and a resume. */
    public const int RESUME_AFTER_HOURS = 72;

    public function __construct(private WhatsAppChat $chat) {}

    public function refusal(Conversation $conversation, SendKind $kind): ?SendRefusal
    {
        return $this->silenced($conversation) ?? $this->template($kind->template()) ?? $this->timing($conversation, $kind);
    }

    /**
     * A failed message sent again: a template only waits for Meta's approval (it is the same send, not another resume), text
     * and files for the window.
     */
    public function refusalToRetry(Conversation $conversation, ConversationMessage $message): ?SendRefusal
    {
        return $this->silenced($conversation) ?? match ($message->type) {
            MessageType::Template => $this->template($message->template ?? ''),
            default => $this->timing($conversation, SendKind::Text),
        };
    }

    /** For the button of a demo request whose phone has no conversation yet. */
    public function refusalToStart(DemoLead $lead): ?SendRefusal
    {
        return match (true) {
            ! $this->chat->available() => SendRefusal::Unavailable,
            $this->chat->optedOut($lead->whatsapp) => SendRefusal::OptedOut,
            default => $this->template(SendKind::Start->template()),
        };
    }

    /** WHATSAPP_ENABLED: off, nothing is offered (no start, no menu without history); paused, it is offered and refused. */
    public function offered(): bool
    {
        return $this->chat->enabled();
    }

    /** For the list of demo requests: only what holds for every phone (the pause, the first template's approval). */
    public function refusalToOffer(): ?SendRefusal
    {
        return $this->chat->available() ? $this->template(SendKind::Start->template()) : SendRefusal::Unavailable;
    }

    private function silenced(Conversation $conversation): ?SendRefusal
    {
        return match (true) {
            ! $this->chat->available() => SendRefusal::Unavailable,
            $conversation->closed_at !== null => SendRefusal::Closed,
            $this->chat->optedOut($conversation->phone) => SendRefusal::OptedOut,
            default => null,
        };
    }

    private function template(?string $template): ?SendRefusal
    {
        return $template === null || $this->chat->templateEnabled($template) ? null : SendRefusal::TemplatePending;
    }

    private function timing(Conversation $conversation, SendKind $kind): ?SendRefusal
    {
        $now = Carbon::now();

        return match ($kind) {
            SendKind::Start => null,
            SendKind::Text, SendKind::Attachment => $conversation->windowOpen($now) ? null : SendRefusal::WindowClosed,
            SendKind::Resume => match (true) {
                $conversation->unanswered_templates >= self::MAX_RESUMES => SendRefusal::ResumeExhausted,
                $conversation->windowOpen($now), $conversation->last_template_at?->isAfter($now->copy()->subHours(self::RESUME_AFTER_HOURS)) => SendRefusal::ResumeTooSoon,
                default => null,
            },
        };
    }
}
