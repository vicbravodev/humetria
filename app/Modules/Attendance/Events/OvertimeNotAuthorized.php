<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Events;

/**
 * Days with overtime of a person passed to not authorized (criterio 2.10): one per person and decision of RH, however many
 * days, with the last decision taken. Dispatched once every day is committed. Ids only: never the reason nor the minutes.
 */
final readonly class OvertimeNotAuthorized
{
    public function __construct(public string $employeeId, public string $decisionId) {}
}
