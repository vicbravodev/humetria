<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Support;

use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\ChatMediaFile;
use App\Modules\Messaging\Data\SendOutcome;

/**
 * The chat of the tests: answers the scripted outcomes in order, then accepts with a fresh id, and remembers what it was asked.
 * Its switches are public for the test to turn.
 */
final class FakeWhatsAppChat implements WhatsAppChat
{
    /** Off, it is never available either, as the null chat. */
    public bool $enabled = true;

    public bool $available = true;

    /** @var list<string> */
    public array $optedOut = [];

    /** @var list<string> */
    public array $disabledTemplates = [];

    /** @var array<string, ChatMediaFile> what download() answers, by media id */
    public array $downloads = [];

    /** @var list<SendOutcome> */
    private array $outcomes = [];

    /** @var list<array<string, mixed>> */
    private array $sent = [];

    /** @var list<string> */
    private array $read = [];

    public function script(SendOutcome ...$outcomes): void
    {
        $this->outcomes = array_values($outcomes);
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function available(): bool
    {
        return $this->enabled && $this->available;
    }

    public function optedOut(string $e164): bool
    {
        return in_array($e164, $this->optedOut, true);
    }

    public function templateEnabled(string $key): bool
    {
        return ! in_array($key, $this->disabledTemplates, true);
    }

    public function template(string $to, string $key, array $parameters, string $callbackId): SendOutcome
    {
        return $this->record(['kind' => 'template', 'to' => $to, 'content' => $key, 'callbackId' => $callbackId, 'parameters' => $parameters]);
    }

    public function text(string $to, string $body, string $callbackId): SendOutcome
    {
        return $this->record(['kind' => 'text', 'to' => $to, 'content' => $body, 'callbackId' => $callbackId]);
    }

    public function media(string $to, ChatMediaFile $file, string $callbackId, ?string $caption): SendOutcome
    {
        return $this->record(['kind' => 'media', 'to' => $to, 'content' => $file->name, 'callbackId' => $callbackId, 'caption' => $caption]);
    }

    public function markRead(string $providerMessageId): void
    {
        $this->read[] = $providerMessageId;
    }

    public function download(string $mediaId, string $toPath, int $maxBytes): ?ChatMediaFile
    {
        return $this->downloads[$mediaId] ?? null;
    }

    /** @return list<array<string, mixed>> each send: its kind, phone, content (text, template key or file name) and callback id */
    public function sent(): array
    {
        return $this->sent;
    }

    /** @return list<string> the message ids marked read */
    public function read(): array
    {
        return $this->read;
    }

    /** @param array<string, mixed> $send */
    private function record(array $send): SendOutcome
    {
        $this->sent[] = $send;

        return array_shift($this->outcomes) ?? SendOutcome::accepted('wamid.fake-chat-'.count($this->sent));
    }
}
