<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

/**
 * How the money of an advance stood once its proof was accepted, in cents: what the person still owes, what they returned,
 * and what was missing (reimbursed apart). Null where it does not apply.
 */
final readonly class Settlement
{
    public function __construct(public ?int $owedCents = null, public ?int $returnedCents = null, public ?int $missingCents = null) {}
}
