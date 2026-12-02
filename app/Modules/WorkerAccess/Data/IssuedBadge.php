<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Data;

/** A badge just issued: its code, shown once to be printed, and the badge it replaced, if there was one in use. */
final readonly class IssuedBadge
{
    public function __construct(
        public string $badgeId,
        public string $code,
        public ?string $replacedId,
    ) {}
}
