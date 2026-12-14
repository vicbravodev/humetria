<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Data;

use Carbon\CarbonImmutable;

/**
 * What the person changes of an expense kept to ask for later, in whole cents: what is not given (null) stays as it was.
 * A description or a reason given blank is taken off.
 */
final readonly class DraftChanges
{
    public function __construct(
        public ?int $amountCents = null,
        public ?string $categoryId = null,
        public ?CarbonImmutable $spentOn = null,
        public ?string $description = null,
        /** Why it goes past the policy, as the person wrote it. */
        public ?string $overrunReason = null,
    ) {}
}
