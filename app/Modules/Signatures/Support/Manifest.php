<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Support;

use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;

/**
 * The canonical manifest of an acta and its SHA-256: the company, who signs and their name of that moment, the document
 * (its text by its hash, with CRLF read as LF), the stroke's hash and the acta's own id as nonce. A key signs this hash.
 * The brand (logo, color) never enters it: the acta is printed with the brand of the day.
 */
final class Manifest
{
    /** The 32 raw bytes of the manifest's SHA-256. */
    public static function hash(string $tenantId, Signer $signer, string $signerName, SignableDocument $document, ?Stroke $stroke, string $signatureId): string
    {
        return hash('sha256', self::canonical($tenantId, $signer, $signerName, $document, $stroke, $signatureId), true);
    }

    /** The same hash, in hex. */
    public static function hex(string $tenantId, Signer $signer, string $signerName, SignableDocument $document, ?Stroke $stroke, string $signatureId): string
    {
        return bin2hex(self::hash($tenantId, $signer, $signerName, $document, $stroke, $signatureId));
    }

    private static function canonical(string $tenantId, Signer $signer, string $signerName, SignableDocument $document, ?Stroke $stroke, string $signatureId): string
    {
        return json_encode([
            'v' => 1,
            'tenant' => $tenantId,
            'signer' => [
                'type' => $signer->employeeId !== null ? 'person' : 'account',
                'id' => $signer->employeeId ?? $signer->userId,
                'name' => $signerName,
            ],
            'document' => [
                'kind' => $document->kind,
                'reference' => $document->reference,
                'title' => $document->title,
                'text_sha256' => hash('sha256', str_replace("\r\n", "\n", $document->text)),
                'file_sha256' => $document->fileSha256,
            ],
            'stroke_sha256' => $stroke?->sha256(),
            'nonce' => $signatureId,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
