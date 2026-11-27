<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

/**
 * The caps a person's expenses follow (diseño §5.5), in whole cents; null is no cap. Without a policy, none.
 */
final readonly class PolicyTerms
{
    /**
     * @param  array<string, int>  $caps  the most per line, by category id
     */
    public function __construct(private array $caps = [], private ?int $noInvoiceCap = null) {}

    public function capFor(string $categoryId): ?int
    {
        return $this->caps[$categoryId] ?? null;
    }

    public function noInvoiceCap(): ?int
    {
        return $this->noInvoiceCap;
    }
}
