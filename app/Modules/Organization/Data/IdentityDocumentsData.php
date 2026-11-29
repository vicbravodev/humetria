<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

/**
 * A person's CURP, RFC and NSS; null when the company does not have it.
 */
final readonly class IdentityDocumentsData
{
    public function __construct(
        public ?string $curp,
        public ?string $rfc,
        public ?string $nss,
    ) {}
}
