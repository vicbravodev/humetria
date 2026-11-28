<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Data;

/**
 * The onboardings of a company by their counts: the files still open, those whose person still owes a required document
 * (not handed in, or rejected) and those with a document waiting for RH's review.
 */
final readonly class OnboardingStandingData
{
    public function __construct(
        public int $open,
        public int $withPendingDocuments,
        public int $inReview,
    ) {}
}
