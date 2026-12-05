<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Data;

/**
 * How a signature ended: `signed` with its acta's id; `unverified` when the key's answer does not prove the person who began
 * signed (or the pending expired or was used); `changed` when the document is no longer the one that was signed.
 */
final readonly class SignatureResult
{
    /**
     * @param  'signed'|'unverified'|'changed'  $status
     */
    public function __construct(public string $status, public ?string $signatureId) {}
}
