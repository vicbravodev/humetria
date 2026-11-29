<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerSection;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;

/** «Vacantes internas» in the person's start, only while the company has one open for its own people (internal or both). */
final readonly class InternalVacanciesWorkerSection implements WorkerSection
{
    public function __construct(private Companies $companies) {}

    public function for(WorkerIdentity $person): ?WorkerSectionLink
    {
        // The vacancies first: most days there is none, and then the company is not read again.
        if (! InternalVacancies::open()->exists()) {
            return null;
        }

        $company = $this->companies->current();

        if ($company->stopped('recruitment')) {
            return null;
        }

        return new WorkerSectionLink('internal-jobs', 'Vacantes internas', 'Puestos abiertos para la gente de la empresa', route('portal.internal-jobs.index', $company->slug));
    }
}
