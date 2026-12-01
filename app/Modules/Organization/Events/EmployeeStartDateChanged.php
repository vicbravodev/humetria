<?php

declare(strict_types=1);

namespace App\Modules\Organization\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A person's hire date (`hired_on`) or recognized seniority (`seniority_on`) changed: what counts their years changed. Not when the
 * person is added. Dispatched once the change is committed.
 */
final readonly class EmployeeStartDateChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public string $tenantId,
        public string $employeeId,
    ) {}
}
