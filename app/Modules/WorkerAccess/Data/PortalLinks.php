<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Data;

/** Where each tab of the portal's bar goes; `weekUrl` is null where the company has no registro de jornada. */
final readonly class PortalLinks
{
    public function __construct(
        public string $homeUrl,
        public ?string $weekUrl,
        public string $pendingUrl,
        public string $accountUrl,
    ) {}
}
