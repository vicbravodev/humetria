<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

/**
 * What came of recording a person's documents: `saved`, `invalid` or `duplicate`, and the document at fault ('curp', 'rfc'
 * or 'nss'), null when it was saved or the person is not of the company.
 */
final readonly class IdentityOutcome
{
    public function __construct(
        public string $status,
        public ?string $field,
    ) {}
}
