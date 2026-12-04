<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

use App\Modules\Messaging\Data\ChatMediaFile;
use App\Modules\Messaging\Data\SendOutcome;

/**
 * WhatsApp as a conversation (Conversations writes to whoever asked for a demo): templates, free text and files, read receipts,
 * and the switches that decide whether anything may go out. It records nothing of these messages, not even their id: the caller
 * keeps them. `callbackId` travels in `biz_opaque_callback_data` so a status that arrives before the id resolves. Never throws for
 * a provider failure: it answers with a failed outcome. It does not check the pause nor the opt-outs itself: the caller asks
 * available() and optedOut() first, as the notices do.
 */
interface WhatsAppChat
{
    /** WHATSAPP_ENABLED: the function exists in this deployment, paused or not. Off, it is not offered at all. */
    public function enabled(): bool;

    /** The function is on, the operator has not paused it and no automatic pause is open. */
    public function available(): bool;

    /** Any opt-out of this phone stands, for every company or for one. */
    public function optedOut(string $e164): bool;

    /** Meta approved it and it is in `whatsapp.templates.enabled`. */
    public function templateEnabled(string $key): bool;

    /** @param list<string> $parameters the body variables, in the order the template declares them */
    public function template(string $to, string $key, array $parameters, string $callbackId): SendOutcome;

    /** Free text: Meta takes it only inside the 24 hours the person's last message opens. */
    public function text(string $to, string $body, string $callbackId): SendOutcome;

    /**
     * Uploads the file to the number and sends it by its id: an image, video or audio by its mime, anything else as a document
     * with its name. The caption goes with everything but audio.
     */
    public function media(string $to, ChatMediaFile $file, string $callbackId, ?string $caption): SendOutcome;

    /** Best effort: a failure only leaves the double check grey in the person's phone. */
    public function markRead(string $providerMessageId): void;

    /** Streams a received file to the local `toPath`; null, and no file left, when it fails or is over `maxBytes`. */
    public function download(string $mediaId, string $toPath, int $maxBytes): ?ChatMediaFile;
}
