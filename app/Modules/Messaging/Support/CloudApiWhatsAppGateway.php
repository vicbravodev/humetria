<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Support;

use App\Modules\Messaging\Contracts\WhatsAppGateway;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\OutboundMessage;
use App\Modules\Messaging\Data\SendOutcome;
use Closure;

/**
 * Sends the template through Meta's Cloud API. The message id travels in `biz_opaque_callback_data`, which Meta hands back in
 * the status webhooks, because a message's state cannot be asked for later.
 *
 * Verified against Meta's sandbox on 2026-11-18 (docs/operations/whatsapp-validacion.md): `biz_opaque_callback_data` comes back
 * as sent in the `sent`, `delivered` and `read` statuses. Still to confirm: the button payload of a quick reply (needs an
 * approved template with a button).
 */
final class CloudApiWhatsAppGateway implements WhatsAppGateway
{
    public function __construct(private readonly PhoneForMeta $phones, private readonly MetaCloudApi $api) {}

    public function send(OutboundMessage $message): SendOutcome
    {
        return $this->post($message->to, fn (string $to): array => $this->api->templatePayload($message, $to));
    }

    public function sendText(string $to, string $body): SendOutcome
    {
        return $this->post($to, fn (string $meta): array => ['messaging_product' => 'whatsapp', 'to' => $meta, 'type' => 'text', 'text' => ['body' => $body]]);
    }

    /** @param Closure(string): array<string, mixed> $payload the body to send, given the phone as Meta writes it */
    private function post(string $phone, Closure $payload): SendOutcome
    {
        $to = $this->phones->toMeta($phone);

        // Not a Mexican mobile: there is no WhatsApp account to reach, and nothing leaves.
        if ($to === null) {
            return SendOutcome::failed(FailureCause::NoWhatsappAccount);
        }

        return $this->api->sendMessage($payload($to));
    }
}
