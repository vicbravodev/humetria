<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Support;

use App\Modules\Conversations\Enums\MessageType;
use App\Modules\Conversations\Enums\SendKind;
use App\Modules\Conversations\Enums\SendRefusal;
use App\Modules\Conversations\Jobs\SendTeamNotices;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Models\StaffNotificationPreference;
use App\Modules\Demos\Contracts\DemoLeads;
use App\Modules\Demos\Data\DemoLead;
use App\Modules\Messaging\Contracts\WhatsAppChat;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/**
 * What the screen of the conversations shows, as plain arrays: the rows of the list, the conversation open, its messages and the
 * start from a demo request. Nothing of Meta (its ids) nor of the disk (paths) leaves here: a file is its name, its size and the
 * address that serves it to whoever attends.
 *
 * @phpstan-type InboxRow array{id: string, company: string, contact_name: string, preview: string|null, time: string, unread: int, awaiting_reply: bool, window_open: bool, closed: bool}
 * @phpstan-type MessageFile array{name: string|null, size: int|null, url: string|null, failed: bool}
 * @phpstan-type MessageRow array{id: string, direction: string, type: string, body: string|null, time: string, day: string, status: string, failure_cause: string|null, retryable: bool, automatic: bool, file: MessageFile|null}
 */
final readonly class ConversationPages
{
    /** Messages per «Ver mensajes anteriores». */
    public const int MESSAGES_PER_BATCH = 50;

    /** The most batches one screen holds (1,000 messages): a longer history is a conversation nobody scrolls. */
    public const int MAX_BATCHES = 20;

    /** The columns a message is shown from: never its Meta ids nor where its file lies. */
    private const array MESSAGE_COLUMNS = ['id', 'conversation_id', 'direction', 'type', 'body', 'template', 'status', 'failure_cause', 'automatic', 'file_name', 'file_size', 'file_path', 'download_status', 'occurred_at'];

    /** Why nothing goes out of a conversation kept for reading while WhatsApp is off in this deployment: it is not a pause. */
    public const string OFF = 'WhatsApp no está activo en esta plataforma: la conversación queda para consulta.';

    private const array FILES = [MessageType::Image, MessageType::Document, MessageType::Audio, MessageType::Video];

    public function __construct(private SendRules $rules, private TemplateTexts $texts, private DemoLeads $leads, private WhatsAppChat $chat) {}

    /** Whether the screen may tell to start a conversation: not while WhatsApp is off in this deployment. */
    public function offered(): bool
    {
        return $this->rules->offered();
    }

    /**
     * The rows of a page of the list, each with what its last message says, read in one query for the whole page.
     *
     * @param  LengthAwarePaginator<int, Conversation>  $page
     * @return LengthAwarePaginator<int, InboxRow>
     */
    public function rows(LengthAwarePaginator $page): LengthAwarePaginator
    {
        $last = ConversationMessage::query()
            ->selectRaw('distinct on (conversation_id) conversation_id, type, body, template, file_name')
            ->whereIn('conversation_id', $page->getCollection()->modelKeys())
            ->orderBy('conversation_id')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->get()
            ->keyBy('conversation_id');
        $now = Carbon::now();

        return $page->through(fn (Conversation $conversation): array => [
            'id' => $conversation->id,
            'company' => $conversation->company,
            'contact_name' => $conversation->contact_name,
            'preview' => ($message = $last->get($conversation->id)) === null ? null : $this->preview($conversation, $message),
            'time' => $this->when($conversation->last_message_at, $now, 'HH:mm'),
            'unread' => $conversation->unread_count,
            'awaiting_reply' => $conversation->awaiting_reply,
            'window_open' => $conversation->windowOpen($now),
            'closed' => $conversation->closed_at !== null,
        ]);
    }

    /** @return array<string, mixed> the header and the composer of the conversation open */
    public function conversation(Conversation $conversation): array
    {
        $now = Carbon::now();
        $lead = $this->leads->find($conversation->demo_request_id);
        $refusal = $this->rules->refusal($conversation, SendKind::Text);

        return [
            'id' => $conversation->id,
            'company' => $conversation->company,
            'contact_name' => $conversation->contact_name,
            'phone' => $conversation->phone,
            'request' => $lead === null ? null : ['id' => $lead->id, 'status' => $lead->statusLabel],
            'unread' => $conversation->unread_count,
            'window_minutes_left' => $conversation->windowOpen($now) && $conversation->last_inbound_at !== null
                ? (int) floor($now->diffInMinutes($conversation->last_inbound_at->copy()->addHours(Conversation::WINDOW_HOURS)))
                : null,
            'refusal' => $refusal === null ? null : ($this->rules->offered() ? $refusal->label() : self::OFF),
            // Once text cannot go out because the window closed, only the resume template can: its words, or why not yet.
            'resume' => $refusal === SendRefusal::WindowClosed ? [
                'preview' => $this->texts->of(SendKind::Resume->template(), $conversation->contact_name, $conversation->company),
                'refusal' => $this->rules->refusal($conversation, SendKind::Resume)?->label(),
            ] : null,
        ];
    }

    /**
     * The newest messages, 50 more for each batch asked for («Ver mensajes anteriores»), newest first: one page that grows, so the
     * screen's refresh keeps every message loaded up to date.
     *
     * @return LengthAwarePaginator<int, MessageRow>
     */
    public function messages(Conversation $conversation, int $older): LengthAwarePaginator
    {
        $batches = 1 + min(max($older, 0), self::MAX_BATCHES - 1);
        $now = Carbon::now();
        // While WhatsApp is off nothing goes out again: «Reintentar» would do nothing.
        $offered = $this->rules->offered();

        return $conversation->messages()
            ->select(self::MESSAGE_COLUMNS)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(self::MESSAGES_PER_BATCH * $batches, pageName: 'messages_page', page: 1)
            ->through(fn (ConversationMessage $message): array => [
                'id' => $message->id,
                'direction' => $message->direction->value,
                'type' => $message->type->value,
                'body' => $message->type === MessageType::Template ? $this->texts->of($message->template, $conversation->contact_name, $conversation->company) : $message->body,
                'time' => $message->occurred_at->setTimezone($this->zone())->format('H:i'),
                'day' => $this->when($message->occurred_at, $now, null),
                'status' => $message->status->value,
                'failure_cause' => $message->failure_cause?->value,
                'retryable' => $offered && $message->retryable(),
                'automatic' => $message->automatic,
                'file' => in_array($message->type, self::FILES, true) ? [
                    'name' => $message->file_name,
                    'size' => $message->file_size,
                    'url' => $message->file_path === null ? null : route('conversations.file', $message, false),
                    'failed' => $message->file_path === null && $message->download_status?->value === 'failed',
                ] : null,
            ]);
    }

    /** @return array<string, mixed>|null «Escribir por WhatsApp» from a request: who it goes to, what it says and why it cannot yet; null while WhatsApp is off */
    public function start(DemoLead $lead): ?array
    {
        return ! $this->rules->offered() ? null : [
            'demo_request_id' => $lead->id,
            'company' => $lead->company,
            'contact_name' => $lead->contactName,
            'request_status' => $lead->statusLabel,
            'preview' => $this->texts->of(SendKind::Start->template(), $lead->contactName, $lead->company),
            'refusal' => $this->rules->refusalToStart($lead)?->label(),
        ];
    }

    /**
     * «Mis avisos» of a person: email and browser on, WhatsApp off, until they save otherwise; WhatsApp is offered while it exists
     * in this deployment, and says so while Meta has not approved its template.
     *
     * @return array{email: bool, browser: bool, whatsapp: bool, whatsapp_phone: string|null, whatsapp_offered: bool, whatsapp_approved: bool}
     */
    public function notices(int $userId): array
    {
        $preference = StaffNotificationPreference::query()->where('user_id', $userId)->first();

        return [
            'email' => $preference === null || $preference->email,
            'browser' => $preference === null || $preference->browser,
            'whatsapp' => $preference !== null && $preference->whatsapp,
            'whatsapp_phone' => $preference?->whatsapp_phone,
            'whatsapp_offered' => $this->rules->offered(),
            'whatsapp_approved' => $this->chat->templateEnabled(SendTeamNotices::TEMPLATE),
        ];
    }

    /** What a row of the list says of its last message: its text, or what it carries. */
    private function preview(Conversation $conversation, ConversationMessage $message): string
    {
        return match ($message->type) {
            MessageType::Template => $this->texts->of($message->template, $conversation->contact_name, $conversation->company) ?? 'Plantilla',
            MessageType::Image => $message->body ?? 'Imagen',
            MessageType::Video => $message->body ?? 'Video',
            MessageType::Audio => 'Audio',
            MessageType::Document => $message->file_name ?? 'Documento',
            MessageType::Unsupported => 'Mensaje no compatible',
            MessageType::Text, MessageType::Button => $message->body ?? '',
        };
    }

    /** «Hoy» (or the hour, with `$today`), «Ayer», «28 nov», or «28 nov 2025» from another year, in the display time zone. */
    private function when(CarbonInterface $at, CarbonInterface $now, ?string $today): string
    {
        $local = $at->copy()->setTimezone($this->zone());
        $here = $now->copy()->setTimezone($this->zone());

        return match (true) {
            $local->isSameDay($here) => $today === null ? 'Hoy' : $local->format('H:i'),
            $local->isSameDay($here->copy()->subDay()) => 'Ayer',
            // Carbon's Spanish months end in a dot ("nov."); the design system writes "28 nov".
            default => str_replace('.', '', $local->locale('es')->isoFormat($local->isSameYear($here) ? 'D MMM' : 'D MMM YYYY')),
        };
    }

    private function zone(): string
    {
        return config()->string('app.display_timezone');
    }
}
