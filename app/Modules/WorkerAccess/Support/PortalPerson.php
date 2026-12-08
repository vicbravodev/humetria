<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

/** Who holds a portal: their name, where their emails go, and whether they still work here. */
final readonly class PortalPerson
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $email,
        public bool $active,
        public ?string $workCenterId = null,
    ) {}
}
