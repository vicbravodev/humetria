<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Data;

use Carbon\CarbonImmutable;

/** What a receipt checks of a stamped CFDI of income: who issued it, to whom, for how much, when and for what. */
final readonly class CfdiFacts
{
    /**
     * @param  list<array{key: string, amount: int}>  $concepts  Each concept's ClaveProdServ with its Importe in millionths of
     *                                                           a peso (a CFDI writes up to six decimals), in the order of the invoice.
     */
    public function __construct(
        public string $uuid,
        public string $issuerRfc,
        public string $receiverRfc,
        public int $totalCents,
        public CarbonImmutable $issuedOn,
        public array $concepts,
        /** The name the invoice gives its issuer; a CFDI 3.3 may leave it out. */
        public ?string $issuerName = null,
        /** The rest of what it says (its taxes, how it was paid, its concepts); the reader always gives it. */
        public ?CfdiBreakdown $breakdown = null,
    ) {}
}
