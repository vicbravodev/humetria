<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Data;

/** A badge and its PIN the server verified, as SignedBy is a key's signature: the badge and the person it belongs to. */
final readonly class BadgeSigned
{
    public function __construct(
        public string $badgeId,
        public string $employeeId,
    ) {}
}
