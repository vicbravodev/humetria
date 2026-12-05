<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * The signatures begun and not yet completed, in the cache under the company and a random id, for `signatures.pending_seconds`.
 * Each one is taken once. It is kept as encrypted JSON, as the acta keeps its text (the document may carry a contract or a
 * salary), and read back field by field: anything else is no pending.
 */
final readonly class PendingStore
{
    public function __construct(private CurrentTenant $tenant) {}

    /** Keeps `$pending` and gives the id to take it with. */
    public function put(PendingSigning $pending): string
    {
        $id = Str::uuid()->toString();
        $document = $pending->document;
        $json = json_encode([
            'document' => [
                'kind' => $document->kind, 'reference' => $document->reference, 'title' => $document->title, 'text' => $document->text,
                'fileSha256' => $document->fileSha256, 'withStroke' => $document->withStroke, 'onTablet' => $document->onTablet,
                'unsignedUrl' => $document->unsignedUrl, 'returnUrl' => $document->returnUrl, 'answer' => $document->answer,
            ],
            'employee' => $pending->signer->employeeId,
            'user' => $pending->signer->userId,
            'name' => $pending->signerName,
            'stroke' => $pending->stroke?->toArray(),
            'signature' => $pending->signatureId,
        ], JSON_THROW_ON_ERROR);
        Cache::put($this->key($id), Crypt::encryptString($json), config()->integer('signatures.pending_seconds'));

        return $id;
    }

    /** The signature begun under `$id` in this company, taken now; null when there is none (never kept, expired or taken). */
    public function take(string $id): ?PendingSigning
    {
        $held = Cache::pull($this->key($id));

        try {
            $data = is_string($held) ? json_decode(Crypt::decryptString($held), true) : null;
        } catch (DecryptException) {
            return null;
        }

        return is_array($data) ? self::pending($data) : null;
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function pending(array $data): ?PendingSigning
    {
        $document = is_array($data['document'] ?? null) ? self::document($data['document']) : null;
        $stroke = Stroke::fromInput($data['stroke'] ?? null);
        $signer = self::signer($data['employee'] ?? null, $data['user'] ?? null);
        $name = $data['name'] ?? null;
        $signature = $data['signature'] ?? null;

        if ($document === null || $signer === null || ! is_string($name) || ! is_string($signature) || ($stroke === null && ($data['stroke'] ?? null) !== null)) {
            return null;
        }

        return new PendingSigning($document, $signer, $name, $stroke, $signature);
    }

    /** A person or an account: exactly one. */
    private static function signer(mixed $employee, mixed $user): ?Signer
    {
        return match (true) {
            is_string($employee) && $user === null => Signer::person($employee),
            $employee === null && is_int($user) => Signer::account($user),
            default => null,
        };
    }

    /**
     * @param  array<mixed>  $fields
     */
    private static function document(array $fields): ?SignableDocument
    {
        [$kind, $reference, $title, $text, $returnUrl] = [$fields['kind'] ?? null, $fields['reference'] ?? null, $fields['title'] ?? null, $fields['text'] ?? null, $fields['returnUrl'] ?? null];
        [$file, $unsignedUrl, $answer] = [$fields['fileSha256'] ?? null, $fields['unsignedUrl'] ?? null, $fields['answer'] ?? null];
        $flags = [$fields['withStroke'] ?? null, $fields['onTablet'] ?? null];

        if (! is_string($kind) || ! is_string($reference) || ! is_string($title) || ! is_string($text) || ! is_string($returnUrl)
            || ! (is_string($file) || $file === null) || ! (is_string($unsignedUrl) || $unsignedUrl === null)
            || ! is_bool($flags[0]) || ! is_bool($flags[1]) || ! is_array($answer)) {
            return null;
        }

        return new SignableDocument($kind, $reference, $title, $text, $file, $flags[0], $flags[1], $unsignedUrl, $returnUrl, self::answer($answer));
    }

    /**
     * @param  array<mixed>  $answer
     * @return array<string, scalar>
     */
    private static function answer(array $answer): array
    {
        $kept = [];

        foreach ($answer as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $kept[$key] = $value;
            }
        }

        return $kept;
    }

    private function key(string $id): string
    {
        return 'signatures:pending:'.$this->tenant->id().':'.hash('sha256', $id);
    }
}
