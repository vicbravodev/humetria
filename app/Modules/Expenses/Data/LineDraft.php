<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Data;

use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Exceptions\RequestRefused;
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
        /** Why it goes past the policy, as the person wrote it; asked whenever it does. */
        public ?string $overrunReason = null,
        /** How it was paid, of what was spent of an advance: the person's money or the advance unless they say otherwise. */
        public PaidWith $paidWith = PaidWith::Own,
    ) {}

    public function hasReceipt(): bool
    {
        return $this->xml !== null || $this->pdf !== null || $this->photo !== null;
    }

    /**
     * Why it goes past the policy, as the person wrote it, trimmed.
     *
     * @throws RequestRefused overrun_reason_missing, said of the line `$index`
     */
    public function overrunReasonOrRefuse(?int $index = null): string
    {
        $reason = trim($this->overrunReason ?? '');

        return $reason === '' ? throw new RequestRefused('overrun_reason_missing', $index) : $reason;
    }

    /** Why it goes past the policy, as the person wrote it, trimmed; null when they wrote nothing. */
    public function writtenOverrunReason(): ?string
    {
        $reason = trim($this->overrunReason ?? '');

        return $reason === '' ? null : $reason;
    }

    public function withCategory(string $categoryId): self
    {
        return new self($categoryId, $this->amountCents, $this->spentOn, $this->description, $this->pdf, $this->photo, $this->xml, $this->overrunReason, $this->paidWith);
    }
}
