<?php

declare(strict_types=1);

namespace App\Modules\Organization\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A person was moved to another position, whether their work center changed or not. Dispatched once the change is committed.
 */
final readonly class EmployeePositionChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public string $tenantId,
        public string $employeeId,
    ) {}
}
