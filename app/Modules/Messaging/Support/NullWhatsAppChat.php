<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Support;

use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\ChatMediaFile;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\SendOutcome;

/**
 * The chat while WHATSAPP_ENABLED is false: the function does not exist in this deployment, so it is not offered and nothing leaves.
 */
final class NullWhatsAppChat implements WhatsAppChat
{
    public function enabled(): bool
    {
        return false;
    }

    public function available(): bool
    {
        return false;
    }

    public function optedOut(string $e164): bool
    {
        return false;
    }

    public function templateEnabled(string $key): bool
    {
        return false;
    }

    public function template(string $to, string $key, array $parameters, string $callbackId): SendOutcome
    {
        return SendOutcome::failed(FailureCause::Disabled);
    }

    public function text(string $to, string $body, string $callbackId): SendOutcome
    {
        return SendOutcome::failed(FailureCause::Disabled);
    }

    public function media(string $to, ChatMediaFile $file, string $callbackId, ?string $caption): SendOutcome
    {
        return SendOutcome::failed(FailureCause::Disabled);
    }

    public function markRead(string $providerMessageId): void {}

    public function download(string $mediaId, string $toPath, int $maxBytes): ?ChatMediaFile
    {
        return null;
    }
}
