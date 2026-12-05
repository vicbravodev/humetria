<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Data;

/**
 * The actas of the company by their counts, as Humi tells them: signed by module (the prefix of the document's kind,
 * `disclosure`, `seating`…) and level, and what each module waits to be signed. Never who, what nor an acta's folio.
 */
final readonly class SignatureCounts
{
    /**
     * @param  array<string, array{strong: int, medium: int}>  $signedByModule
     * @param  array<string, int>  $pendingByModule  only the modules waiting for at least one signature
     */
    public function __construct(public array $signedByModule, public array $pendingByModule) {}
}
