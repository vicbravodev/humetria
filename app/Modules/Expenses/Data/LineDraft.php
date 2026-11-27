<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Data;

use Carbon\CarbonImmutable;

/**
 * A line of what a person asks for: its category and its amount in whole cents. What was spent (a reimbursement) also
 * brings its day, an optional description and its receipt: the paths of the uploaded PDF or photo, already received.
 */
final readonly class LineDraft
{
    public function __construct(
        public string $categoryId,
        public int $amountCents,
        public ?CarbonImmutable $spentOn = null,
        public ?string $description = null,
        public ?string $pdf = null,
        public ?string $photo = null,
    ) {}

    public function hasReceipt(): bool
    {
        return $this->pdf !== null || $this->photo !== null;
    }
}
