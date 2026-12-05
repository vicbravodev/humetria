<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Events;

/**
 * RH resolved requests of a person to correct their record, one or the several of a day at once: one event for all of it,
 * with the first request and whether anything was approved. Dispatched after the commit. Ids only: never the reason, the note
 * or a time.
 */
final readonly class CorrectionResolved
{
    public function __construct(public string $requestId, public string $employeeId, public bool $approved) {}
}
