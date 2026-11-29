<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

/**
 * How the money of an advance stood once its proof was accepted, in cents: what the person still owes, what they returned,
 * and what was missing (reimbursed apart); of a reimbursement, what is paid when a receipt was accepted up to its cap.
 * Null where it does not apply. Whether the person spent nothing of the advance: owing all of it is not that when what
 * they spent the company paid (C-27).
 */
final readonly class Settlement
{
    public function __construct(public ?int $owedCents = null, public ?int $returnedCents = null, public ?int $missingCents = null, public ?int $recognizedCents = null, public bool $nothingSpent = false) {}
}
