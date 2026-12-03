<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Messaging\Contracts\ChatInbox;
use App\Modules\Messaging\Data\ChatReceipt;
use App\Modules\Messaging\Data\ChatStatus;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\InboundChatMessage;
use App\Modules\Messaging\Enums\DeliveryStatus;
use App\Modules\Messaging\Events\WhatsAppMessageAccepted;
use App\Modules\Messaging\Jobs\SendWhatsAppServiceReply;
use App\Modules\Messaging\Models\Delivery;
use App\Modules\Messaging\Models\OptOut;
use App\Modules\Messaging\Support\DeliveryFailures;
use App\Modules\Messaging\Support\MetaStatus;
use App\Modules\Messaging\Support\PhoneForMeta;
use App\Modules\Messaging\Support\RecipientHash;
use App\Modules\Messaging\Support\RecordDeliveryEvent;
use App\Modules\Messaging\Support\TemplateButton;
use App\Modules\Messaging\Support\TemplateRegistry;
use App\Modules\Messaging\Support\WebhookInbox;
use App\Modules\Messaging\Support\WhatsAppErrorMap;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * What a signed webhook of Meta says. Every message is offered first to the conversations (ChatInbox); one of a phone without a
 * conversation goes the way it always did. Statuses go to the history of their message (in its company, whoever is current); a STOP, typed or tapped on
 * the «Dejar de recibir» button, becomes an opt-out, and an ALTA or START from the person lifts it; the quality of the number is logged. Anything else is ignored, and the payload itself is never logged.
 */
final class HandleMetaEvents
{
    private const array STOP_WORDS = ['STOP', 'BAJA', 'ALTO', 'CANCELAR'];

    private const array START_WORDS = ['ALTA', 'START'];

    private const array MEDIA_TYPES = ['image', 'document', 'audio', 'video', 'sticker'];

    public function __construct(
        private readonly WebhookInbox $inbox,
        private readonly Companies $companies,
        private readonly RecordDeliveryEvent $record,
        private readonly DeliveryFailures $failures,
        private readonly WhatsAppErrorMap $errors,
        private readonly RecordOptOut $optOut,
        private readonly LiftOptOut $lift,
        private readonly PhoneForMeta $phones,
        private readonly TemplateRegistry $registry,
        private readonly ChatInbox $chats,
        private readonly RecipientHash $hashes,
    ) {}

    /** @param array<mixed> $payload */
    public function handle(array $payload): void
    {
        $entries = $payload['entry'] ?? null;

        foreach (is_array($entries) ? $entries : [] as $entry) {
            $changes = is_array($entry) ? ($entry['changes'] ?? null) : null;

            foreach (is_array($changes) ? $changes : [] as $change) {
                if (is_array($change) && is_array($change['value'] ?? null)) {
                    $this->change($change['field'] ?? null, $change['value']);
                }
            }
        }
    }

    /** The message a status is about: by Meta's id, or by the id of ours it carried back (a message the job could not finish). */
    public function find(MetaStatus $status): ?Delivery
    {
        $byId = Delivery::query()->where('channel', 'whatsapp')->where('provider_message_id', $status->providerMessageId)->first();

        if ($byId !== null || $status->callbackId === null || ! Str::isUuid($status->callbackId)) {
            return $byId;
        }

        return Delivery::query()->where('channel', 'whatsapp')->whereKey($status->callbackId)->first();
    }

    /** Applies a status to its message, in its company. Used by the webhook and by the reprocessing of orphans. */
    public function apply(Delivery $delivery, MetaStatus $status): void
    {
        $this->companies->enter($delivery->tenant_id);

        $new = $status->deliveryStatus();
        $occurredAt = CarbonImmutable::createFromTimestampUTC($status->timestamp);
        $wasTerminal = $delivery->status->isTerminal();
        $settlesAcceptance = false;

        // A message the job could not finish (unknown) or whose id it did not get to keep: Meta's own id is kept now.
        if ($delivery->provider_message_id === null) {
            $accepted = $new !== DeliveryStatus::Failed;
            $delivery->update(['provider_message_id' => $status->providerMessageId, 'accepted_at' => $accepted ? $occurredAt : null]);
            $settlesAcceptance = $accepted;
        }

        if ($new === DeliveryStatus::Failed) {
            $this->failures->fail($delivery, $this->cause($status), DeliveryStatus::Failed, $occurredAt, announce: ! $wasTerminal);

            return;
        }

        $this->record->handle($delivery, $new, $occurredAt);

        if ($settlesAcceptance) {
            event(new WhatsAppMessageAccepted($delivery->id, $delivery->tenant_id, $this->registry->categoryOf($delivery->template)->value));
        }
    }

    /** Offers a status that is no delivery of a company to the conversations: true when its message is one of theirs. */
    public function offerToChat(MetaStatus $status): bool
    {
        $new = $status->deliveryStatus();
        $cause = $new === DeliveryStatus::Failed ? $this->cause($status)->value : null;

        return $this->chats->status(new ChatStatus($status->providerMessageId, $status->callbackId, $new->value, $status->timestamp, $cause));
    }

    private function cause(MetaStatus $status): FailureCause
    {
        return $status->errorCode === null ? FailureCause::UnknownError : $this->errors->fromCode($status->errorCode);
    }

    /** @param array<mixed> $value */
    private function change(mixed $field, array $value): void
    {
        match ($field) {
            'messages' => $this->messages($value),
            'phone_number_quality_update' => $this->quality($value),
            default => null,
        };
    }

    /** @param array<mixed> $value */
    private function messages(array $value): void
    {
        $statuses = $value['statuses'] ?? null;

        foreach (is_array($statuses) ? $statuses : [] as $raw) {
            $status = is_array($raw) ? MetaStatus::fromPayload($raw) : null;

            if ($status !== null) {
                $this->status($status);
            }
        }

        $messages = $value['messages'] ?? null;

        foreach (is_array($messages) ? $messages : [] as $message) {
            if (is_array($message)) {
                $this->inbound($message);
            }
        }
    }

    private function status(MetaStatus $status): void
    {
        // A notice to the team is no message of anyone's history: its statuses are not kept, not even as orphans.
        if (str_starts_with($status->callbackId ?? '', ChatStatus::TEAM_CALLBACK_PREFIX)) {
            return;
        }

        // The id of the event and its effect are one transaction: if applying it fails, the id is not kept and the retry of Meta is processed.
        DB::transaction(function () use ($status): void {
            $delivery = $this->find($status);

            // A message of a conversation: Conversations keeps its status, and Messaging nothing of it.
            if ($delivery === null && $this->offerToChat($status)) {
                return;
            }

            if ($this->inbox->firstTime('meta', $status->eventId(), $delivery === null ? $status->toOrphan() : null) && $delivery !== null) {
                $this->apply($delivery, $status);
            }
        });
    }

    /** @param array<mixed> $message */
    private function inbound(array $message): void
    {
        $id = $message['id'] ?? null;
        $from = $message['from'] ?? null;
        $type = $message['type'] ?? null;
        $phone = is_string($from) ? $this->phones->fromWaId($from) : null;

        // A reaction is no message to answer: it is not offered to the conversations, and it is never a STOP.
        if (! is_string($id) || $phone === null || ! is_string($type) || $type === 'reaction') {
            return;
        }

        $isStop = $this->isStopRequest($message);
        $isStart = ! $isStop && $this->isStartRequest($message);
        $chat = $this->chatMessage($id, $phone, $type, $message, $isStop, $isStart);

        // What the conversations keep and what it changes here are one transaction: a message that fails halfway is not taken for
        // a repeat when Meta sends it again.
        DB::transaction(function () use ($chat, $id, $phone, $isStop, $isStart): void {
            match ($this->chats->receive($chat)) {
                ChatReceipt::NotMine => $this->notice($id, $phone, $isStop, $isStart),
                ChatReceipt::Stored => $this->conversation($phone, $isStop, $isStart),
                ChatReceipt::Duplicate => null,
            };
        });
    }

    /** A phone without a conversation: only a STOP or an ALTA is remembered, and only by its id; any other message leaves no trace. */
    private function notice(string $id, string $phone, bool $isStop, bool $isStart): void
    {
        if (($isStop || $isStart) && $this->inbox->firstTime('meta', "message:{$id}")) {
            if ($isStop) {
                $this->optOut->handle($phone, 'stop');
            } else {
                // A conversation purged or forgotten leaves its opt-out behind: with no conversation, the ALTA lifts it too.
                $this->reopenChat($phone);
                $this->lift->handle($phone);
            }

            SendWhatsAppServiceReply::dispatch($phone, $isStop ? 'opted_out' : 'opted_in')->afterCommit();
        }
    }

    /**
     * A STOP of a phone with a conversation closes it, remembered as an opt-out of scope `chat`, and never opts out of every
     * company: only of those that wrote to it, as the privacy notice promises. An ALTA reopens it and lifts those too. One reply:
     * the notices one when it changed an opt-out of a company, the conversation one when not.
     */
    private function conversation(string $phone, bool $isStop, bool $isStart): void
    {
        if ($isStop) {
            ['hash' => $hash, 'version' => $version] = $this->hashes->current($phone);
            $row = OptOut::query()->firstOrCreate(['tenant_id' => null, 'recipient_hash' => $hash, 'scope' => 'chat'], ['key_version' => $version, 'source' => 'stop']);

            if ($row->wasRecentlyCreated) {
                Log::info('whatsapp.chat_closed');
            }

            $reply = $this->optOut->handle($phone, 'stop', allowGlobal: false) > 0 ? 'opted_out' : 'chat_closed';
        } elseif ($isStart) {
            $this->reopenChat($phone);
            $reply = $this->lift->handle($phone) > 0 ? 'opted_in' : 'chat_reopened';
        } else {
            return;
        }

        SendWhatsAppServiceReply::dispatch($phone, $reply)->afterCommit();
    }

    /** Deletes the opt-out of the conversations of the phone, under any key; how many rows went. */
    private function reopenChat(string $phone): int
    {
        $reopened = OptOut::query()->toBase()->where('scope', 'chat')->whereIn('recipient_hash', $this->hashes->all($phone))->delete();

        if ($reopened > 0) {
            Log::info('whatsapp.chat_reopened');
        }

        return $reopened;
    }

    /** @param array<mixed> $message */
    private function chatMessage(string $id, string $phone, string $type, array $message, bool $isStop, bool $isStart): InboundChatMessage
    {
        $body = is_array($message[$type] ?? null) ? $message[$type] : [];
        $isMedia = in_array($type, self::MEDIA_TYPES, true);
        $text = match (true) {
            $type === 'text' => $body['body'] ?? null,
            $type === 'button' => $body['text'] ?? null,
            $isMedia => $body['caption'] ?? null,
            default => null,
        };
        $timestamp = $message['timestamp'] ?? null;

        return new InboundChatMessage(
            $id,
            $phone,
            $type,
            is_string($text) ? $text : null,
            $isMedia && is_string($body['id'] ?? null) ? $body['id'] : null,
            $isMedia && is_string($body['mime_type'] ?? null) ? $body['mime_type'] : null,
            $isMedia && is_string($body['filename'] ?? null) ? $body['filename'] : null,
            is_numeric($timestamp) ? (int) $timestamp : CarbonImmutable::now()->getTimestamp(),
            $isStop,
            $isStart,
        );
    }

    /**
     * A STOP typed as text, or a tap on the «Dejar de recibir» button of a template (a message of type `button`).
     *
     * @param  array<mixed>  $message
     */
    private function isStopRequest(array $message): bool
    {
        $type = $message['type'] ?? null;
        $text = is_array($message['text'] ?? null) ? ($message['text']['body'] ?? null) : null;
        $label = is_array($message['button'] ?? null) ? ($message['button']['text'] ?? null) : null;

        return match (true) {
            $type === 'text' && is_string($text) => $this->isStop($text),
            $type === 'button' && is_string($label) => mb_strtoupper(trim($label)) === mb_strtoupper(TemplateButton::OPT_OUT_LABEL),
            default => false,
        };
    }

    /** @param array<mixed> $message */
    private function isStartRequest(array $message): bool
    {
        $text = is_array($message['text'] ?? null) ? ($message['text']['body'] ?? null) : null;

        return ($message['type'] ?? null) === 'text' && is_string($text) && $this->saysAnyOf($text, self::START_WORDS);
    }

    private function isStop(string $text): bool
    {
        return $this->saysAnyOf($text, self::STOP_WORDS);
    }

    /** @param list<string> $words */
    private function saysAnyOf(string $text, array $words): bool
    {
        return in_array(trim(rtrim(mb_strtoupper(trim($text)), '.!')), $words, true);
    }

    /** @param array<mixed> $value */
    private function quality(array $value): void
    {
        $event = $value['event'] ?? null;
        $limit = $value['current_limit'] ?? null;

        Log::warning('whatsapp.quality_changed', ['event' => is_string($event) ? $event : null, 'current_limit' => is_string($limit) ? $limit : null]);
    }
}
