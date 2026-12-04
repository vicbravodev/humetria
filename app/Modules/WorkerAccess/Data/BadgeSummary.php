<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Data;

use Carbon\CarbonImmutable;

/** What RH reads of a person's badge in use: since when, whether they chose their PIN and until when it is locked. Never its code. */
final readonly class BadgeSummary
{
    public function __construct(
        public string $badgeId,
        public CarbonImmutable $issuedAt,
        public bool $pinChosen,
        public ?CarbonImmutable $lockedUntil,
    ) {}
}
