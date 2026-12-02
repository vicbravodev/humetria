<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Support;

use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\OutboundMessage;
use App\Modules\Messaging\Data\SendOutcome;
use App\Modules\Messaging\Models\OptOut;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Http\Client\ConnectionException;

/**
 * The chat through Meta's Cloud API, on the same number and the same request as the notices (MetaCloudApi). Unlike the notices it
 * writes to any country. Logs nothing: no phone, text, file name nor message id.
 */
final class CloudApiWhatsAppChat implements WhatsAppChat
{
    public function __construct(
        private readonly MetaCloudApi $api,
        private readonly PhoneForMeta $phones,
        private readonly WhatsAppSwitch $switch,
        private readonly TemplateRegistry $templates,
        private readonly RecipientHash $hashes,
    ) {}

    public function available(): bool
    {
        return $this->switch->available();
    }

    public function optedOut(string $e164): bool
    {
        $phone = PhoneNumber::e164($e164);

        return $phone !== null && OptOut::query()->whereIn('recipient_hash', $this->hashes->all($phone))->exists();
    }

    public function templateEnabled(string $key): bool
    {
        return $this->templates->enabled($key);
    }

    public function template(string $to, string $key, array $parameters, string $callbackId): SendOutcome
    {
        $language = $this->templates->get($key)->language;

        return $this->post($to, fn (string $meta): array => $this->api->templatePayload(new OutboundMessage($to, $key, $language, $parameters, '', $callbackId), $meta));
    }

    public function text(string $to, string $body, string $callbackId): SendOutcome
    {
        return $this->post($to, fn (string $meta): array => ['messaging_product' => 'whatsapp', 'to' => $meta, 'type' => 'text', 'biz_opaque_callback_data' => $callbackId, 'text' => ['body' => $body]]);
    }

    public function markRead(string $providerMessageId): void
    {
        try {
            $this->api->request()->asJson()->post($this->api->numberUrl('messages'), ['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $providerMessageId]);
        } catch (ConnectionException) {
            // Best effort: the person's phone keeps the grey check.
        }
    }

    /** @param Closure(string): array<string, mixed> $payload the body to send, given the phone as Meta writes it */
    private function post(string $phone, Closure $payload): SendOutcome
    {
        $to = $this->phones->toMetaInternational($phone);

        return $to === null ? SendOutcome::failed(FailureCause::NoWhatsappAccount) : $this->api->sendMessage($payload($to));
    }
}
