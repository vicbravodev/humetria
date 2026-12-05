<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Models\Signature;
use InvalidArgumentException;

/**
 * The canonical manifest of an acta and its SHA-256: the company, who signs and their name of that moment, the document
 * (its text by its hash, with CRLF read as LF), the stroke's hash and the acta's own id as nonce. A key signs this hash.
 * The brand (logo, color) never enters it: the acta is printed with the brand of the day. Every id in it is a canonical
 * lowercase UUID, so the same acta always gives the same manifest.
 */
final class Manifest
{
    /**
     * The 32 raw bytes of the manifest's SHA-256.
     *
     * @throws InvalidArgumentException when the company or the acta's id is not a canonical lowercase UUID
     */
    public static function hash(string $tenantId, Signer $signer, string $signerName, SignableDocument $document, ?Stroke $stroke, string $signatureId): string
    {
        return hash('sha256', self::canonical($tenantId, $signer, $signerName, [
            'kind' => $document->kind,
            'reference' => $document->reference,
            'title' => $document->title,
            'text_sha256' => self::textSha256($document->text),
            'file_sha256' => $document->fileSha256,
        ], $stroke?->sha256(), $signatureId), true);
    }

    /**
     * The same hash, in hex.
     *
     * @throws InvalidArgumentException when the company or the acta's id is not a canonical lowercase UUID
     */
    public static function hex(string $tenantId, Signer $signer, string $signerName, SignableDocument $document, ?Stroke $stroke, string $signatureId): string
    {
        return bin2hex(self::hash($tenantId, $signer, $signerName, $document, $stroke, $signatureId));
    }

    /** The hash of a text as the manifest takes it: CRLF read as LF. */
    public static function textSha256(string $text): string
    {
        return hash('sha256', str_replace("\r\n", "\n", $text));
    }

    /**
     * The hex manifest of a stored acta, rebuilt from its columns and hashes alone: its text is never decrypted, so the
     * acta still verifies if the key that encrypts it is lost.
     *
     * @throws InvalidArgumentException when a stored id is not a canonical lowercase UUID
     */
    public static function ofSignature(Signature $signature): string
    {
        return hash('sha256', self::canonical($signature->tenant_id, self::signerOf($signature), $signature->signer_name, [
            'kind' => $signature->kind,
            'reference' => $signature->reference,
            'title' => $signature->title,
            'text_sha256' => $signature->text_sha256,
            'file_sha256' => $signature->file_sha256,
        ], $signature->stroke_sha256, $signature->id));
    }

    /**
     * Who signed a stored acta: its person, or else its account (the table holds exactly one).
     *
     * @throws InvalidArgumentException when it names neither, or the person's id is not a canonical lowercase UUID
     */
    private static function signerOf(Signature $signature): Signer
    {
        return match (true) {
            $signature->signer_employee_id !== null => Signer::person($signature->signer_employee_id),
            $signature->signer_user_id !== null => Signer::account($signature->signer_user_id),
            default => throw new InvalidArgumentException('An acta names who signed it.'),
        };
    }

    /**
     * @param  array{kind: string, reference: string, title: string, text_sha256: string, file_sha256: ?string}  $document
     *
     * @throws InvalidArgumentException when the company or the acta's id is not a canonical lowercase UUID
     */
    private static function canonical(string $tenantId, Signer $signer, string $signerName, array $document, ?string $strokeSha256, string $signatureId): string
    {
        return json_encode([
            'v' => 1,
            'tenant' => Signer::uuid($tenantId),
            'signer' => [
                'type' => $signer->employeeId !== null ? 'person' : 'account',
                'id' => $signer->employeeId ?? $signer->userId,
                'name' => $signerName,
            ],
            'document' => $document,
            'stroke_sha256' => $strokeSha256,
            'nonce' => Signer::uuid($signatureId),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
