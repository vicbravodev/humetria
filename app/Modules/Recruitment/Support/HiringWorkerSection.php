<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Models\HiringManager;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerSection;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;

/**
 * «Contratación» in the person's start, only for a boss RH marked as hiring manager in a company with Reclutamiento: how
 * many of their interviews wait for their scorecard, a count and nothing about anyone.
 */
final readonly class HiringWorkerSection implements WorkerSection
{
    public function __construct(private Companies $companies, private HiringScope $scope) {}

    public function for(WorkerIdentity $person): ?WorkerSectionLink
    {
        // The mark first: most people have none, and then the company is not read again.
        if (! HiringManager::query()->where('employee_id', $person->employeeId)->exists()) {
            return null;
        }

        $company = $this->companies->current();

        if ($company->stopped('recruitment')) {
            return null;
        }

        return new WorkerSectionLink('hiring', 'Contratación', 'Sus plazas y sus candidatos', route('portal.hiring.show', $company->slug), $this->scope->unscored($person->employeeId)->count());
    }
}
