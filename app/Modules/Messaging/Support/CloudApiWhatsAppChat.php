<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Support;

use App\Modules\Messaging\Contracts\WhatsAppChat;
use App\Modules\Messaging\Data\ChatMediaFile;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\OutboundMessage;
use App\Modules\Messaging\Data\SendOutcome;
use App\Modules\Messaging\Models\OptOut;
use App\Support\PhoneNumber;
use Closure;
use GuzzleHttp\Psr7\Utils;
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

    /** Bound only while WHATSAPP_ENABLED is true. */
    public function enabled(): bool
    {
        return true;
    }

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

    public function media(string $to, ChatMediaFile $file, string $callbackId, ?string $caption): SendOutcome
    {
        if ($this->phones->toMetaInternational($to) === null) {
            return SendOutcome::failed(FailureCause::NoWhatsappAccount);
        }

        $id = $this->upload($file);

        if ($id instanceof FailureCause) {
            return SendOutcome::failed($id);
        }

        $kind = strstr($file->mime, '/', true);
        $type = in_array($kind, ['image', 'video', 'audio'], true) ? $kind : 'document';
        $object = array_filter([
            'id' => $id,
            'caption' => $type === 'audio' ? null : $caption,
            'filename' => $type === 'document' ? $file->name : null,
        ], fn (?string $value): bool => $value !== null);

        return $this->post($to, fn (string $meta): array => ['messaging_product' => 'whatsapp', 'to' => $meta, 'type' => $type, 'biz_opaque_callback_data' => $callbackId, $type => $object]);
    }

    public function markRead(string $providerMessageId): void
    {
        try {
            $this->api->request()->asJson()->post($this->api->numberUrl('messages'), ['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $providerMessageId]);
        } catch (ConnectionException) {
            // Best effort: the person's phone keeps the grey check.
        }
    }

    public function download(string $mediaId, string $toPath, int $maxBytes): ?ChatMediaFile
    {
        // Only Meta's own ids (digits, or a token without separators) become a path of the API.
        if (preg_match('/\A[A-Za-z0-9_-]+\z/', $mediaId) !== 1) {
            return null;
        }

        try {
            $media = $this->api->request()->get($this->api->url($mediaId));
            $url = $media->json('url');
            $mime = $media->json('mime_type');
            $declared = $media->json('file_size');

            if (! is_string($url) || ! $this->onMetaHost($url) || ! is_string($mime) || (is_int($declared) && $declared > $maxBytes)) {
                return null;
            }

            // ponytail: the size Meta declares and the size written are checked; a stream longer than declared is cut only after.
            $saved = $this->api->request()
                ->connectTimeout(config()->integer('whatsapp.timeout_seconds'))
                ->timeout(config()->integer('whatsapp.download_timeout_seconds'))
                ->sink($toPath)
                ->get($url)
                ->successful();
        } catch (ConnectionException) {
            $saved = false;
        }

        $size = $saved ? filesize($toPath) : false;

        if ($size === false || $size > $maxBytes) {
            if (is_file($toPath)) {
                unlink($toPath);
            }

            return null;
        }

        return new ChatMediaFile($toPath, $mime, basename($toPath), $size);
    }

    /** The bearer token goes only over https to a host of `whatsapp.media_hosts`, whatever address Meta's answer carries. */
    private function onMetaHost(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! is_string($host)) {
            return false;
        }

        foreach (config()->array('whatsapp.media_hosts') as $suffix) {
            if (is_string($suffix) && str_ends_with('.'.$host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /** The media id Meta gives the uploaded file, or why it did not take it. The file is streamed, not read into memory. */
    private function upload(ChatMediaFile $file): string|FailureCause
    {
        try {
            $response = $this->api->request()
                ->attach('file', Utils::tryFopen($file->path, 'r'), $file->name, ['Content-Type' => $file->mime])
                ->post($this->api->numberUrl('media'), ['messaging_product' => 'whatsapp', 'type' => $file->mime]);
        } catch (ConnectionException) {
            // Nothing reached the person: worth another attempt.
            return FailureCause::ServerError;
        }

        if (! $response->successful()) {
            return $this->api->failure($response);
        }

        $id = $response->json('id');

        return is_string($id) && $id !== '' ? $id : FailureCause::ServerError;
    }

    /** @param Closure(string): array<string, mixed> $payload the body to send, given the phone as Meta writes it */
    private function post(string $phone, Closure $payload): SendOutcome
    {
        $to = $this->phones->toMetaInternational($phone);

        return $to === null ? SendOutcome::failed(FailureCause::NoWhatsappAccount) : $this->api->sendMessage($payload($to));
    }
}
