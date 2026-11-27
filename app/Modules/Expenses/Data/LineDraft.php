<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Data;

use Carbon\CarbonImmutable;

/**
 * A line of what a person asks for: its category and its amount in whole cents. What was spent (a reimbursement) also
 * brings its day, an optional description and its receipt: the paths of the uploaded PDF or photo, already received, or of
 * the XML of its invoice (with its PDF when it comes). A line with an invoice may come without its category: the invoice
 * says it (SubmitRequest).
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
        public ?string $xml = null,
    ) {}

    public function hasReceipt(): bool
    {
        return $this->xml !== null || $this->pdf !== null || $this->photo !== null;
    }

    public function withCategory(string $categoryId): self
    {
        return new self($categoryId, $this->amountCents, $this->spentOn, $this->description, $this->pdf, $this->photo, $this->xml);
    }
}
