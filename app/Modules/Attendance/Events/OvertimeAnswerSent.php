<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Events;

/**
 * The person was told that RH reviewed their overtime (criterio 2.10): one notice for every day passed to not authorized in a
 * few minutes, dispatched by the job that told them. Id only: never the days, the decision nor the reason.
 */
final readonly class OvertimeAnswerSent
{
    public function __construct(public string $employeeId) {}
}
