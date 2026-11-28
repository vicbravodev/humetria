<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

/**
 * The caps a person's expenses follow (diseño §5.5), in whole cents; null is no cap. Without a policy, none. Whether a
 * receipt over its cap may be accepted for the cap (decided by Victor): on, as a policy is by default.
 */
final readonly class PolicyTerms
{
    /**
     * @param  array<string, int>  $caps  the most per line, by category id
     */
    public function __construct(private array $caps = [], private ?int $noInvoiceCap = null, private bool $acceptUpToCap = true) {}

    public function capFor(string $categoryId): ?int
    {
        return $this->caps[$categoryId] ?? null;
    }

    public function noInvoiceCap(): ?int
    {
        return $this->noInvoiceCap;
    }

    /**
     * The cap a receipt of `$categoryId` is held to: its category's, and without an invoice also the one without invoice,
     * whichever is lower (as the line is marked above the policy); null without either.
     */
    public function capOf(string $categoryId, bool $invoiced): ?int
    {
        $caps = array_filter([$this->capFor($categoryId), $invoiced ? null : $this->noInvoiceCap], is_int(...));

        return $caps === [] ? null : min($caps);
    }

    /** What a receipt of `$amountCents` may be accepted for when it is over its cap and the policy allows it; null otherwise. */
    public function upToCap(string $categoryId, bool $invoiced, int $amountCents): ?int
    {
        $cap = $this->capOf($categoryId, $invoiced);

        return $this->acceptUpToCap && $cap !== null && $amountCents > $cap ? $cap : null;
    }
}
