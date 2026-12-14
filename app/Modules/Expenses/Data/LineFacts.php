<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Data;

use App\Modules\Expenses\Enums\PaidWith;

/**
 * What the policy reads of an expense (LineTerms), the same whether it is kept to ask for later or is a line of a request:
 * its category, its amount in whole cents, whether it has its receipt yet, whether that receipt is an invoice, and how it
 * was paid (the person's money unless said).
 */
final readonly class LineFacts
{
    public function __construct(
        public string $categoryId,
        public int $amountCents,
        public bool $hasReceipt,
        public bool $invoiced,
        public PaidWith $paidWith = PaidWith::Own,
    ) {}
}
