<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Data;

use Carbon\CarbonImmutable;

/** What an invoice to the company says, read before an expense is kept with it: nothing of it is kept. */
final readonly class InvoiceReading
{
    public function __construct(
        /** The name the invoice gives its issuer; a CFDI 3.3 may leave it out. */
        public ?string $issuerName,
        public string $issuerRfc,
        public CarbonImmutable $issuedOn,
        public int $totalCents,
        /** The category of the company the invoice falls in (CategorySuggestion), when one does. */
        public ?string $categoryId,
    ) {}
}
