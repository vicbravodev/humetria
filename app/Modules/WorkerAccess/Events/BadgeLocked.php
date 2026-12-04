<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Events;

/** A badge was locked by its fifth wrong PIN in a row (criterio 5.5). Dispatched after the commit. Ids only. */
final readonly class BadgeLocked
{
    public function __construct(public string $employeeId, public string $badgeId) {}
}
