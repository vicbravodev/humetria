<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A candidate with an accepted offer was hired: brought into the company, back into it, or moved to the vacancy's position
 * if they already worked there. Dispatched once the hire is committed.
 */
final readonly class CandidateHired implements ShouldDispatchAfterCommit
{
    public function __construct(public string $tenantId, public string $employeeId, public string $applicationId) {}
}
