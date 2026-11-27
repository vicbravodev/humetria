<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Data;

/** A line of what a person asks for: its category and its amount in whole cents. */
final readonly class LineDraft
{
    public function __construct(public string $categoryId, public int $amountCents) {}
}
