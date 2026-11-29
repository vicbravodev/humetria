<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerSection;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;

/**
 * «Mi ingreso» first in the start of someone just hired, while their file is not complete, in a company with Ingreso: how
 * many required documents they still owe (to hand in, or sent back by RH).
 */
final readonly class OnboardingWorkerSection implements WorkerSection
{
    public function __construct(private Companies $companies) {}

    public function for(WorkerIdentity $person): ?WorkerSectionLink
    {
        // The file first: most people have none open, and then the company is not read again.
        $file = PortalOnboarding::openFile($person->employeeId);

        if ($file === null) {
            return null;
        }

        $company = $this->companies->current();

        if ($company->stopped('onboarding')) {
            return null;
        }

        $owed = OnboardingDocument::query()->where('onboarding_file_id', $file->id)->where('required', true)->whereIn('status', [DocumentStatus::Pending, DocumentStatus::Rejected])->count();

        return new WorkerSectionLink('onboarding', 'Mi ingreso', 'Sus documentos y sus datos para el contrato', route('portal.onboarding.show', $company->slug), $owed);
    }
}
