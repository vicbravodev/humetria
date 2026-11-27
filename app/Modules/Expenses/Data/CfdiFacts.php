<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Data;

use Carbon\CarbonImmutable;

/** What a receipt checks of a stamped CFDI of income: who issued it, to whom, for how much, when and for what. */
final readonly class CfdiFacts
{
    /**
     * @param  list<string>  $productKeys  The ClaveProdServ of each concept, in the order of the invoice.
     */
    public function __construct(
        public string $uuid,
        public string $issuerRfc,
        public string $receiverRfc,
        public int $totalCents,
        public CarbonImmutable $issuedOn,
        public array $productKeys,
    ) {}
}
