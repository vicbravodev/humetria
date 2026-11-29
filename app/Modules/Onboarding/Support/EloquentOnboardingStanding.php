<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Onboarding\Contracts\OnboardingStanding;
use App\Modules\Onboarding\Data\OnboardingStandingData;
use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use Illuminate\Database\Eloquent\Builder;

/** The counts of the current company's onboardings, each one query. */
final readonly class EloquentOnboardingStanding implements OnboardingStanding
{
    public function current(): OnboardingStandingData
    {
        // A cancelled file (its person left) is not open: nobody can finish it.
        $open = fn (): Builder => OnboardingFile::inProgress();

        return new OnboardingStandingData(
            $open()->count(),
            $open()->whereIn('id', OnboardingDocument::query()->select('onboarding_file_id')->where('required', true)->whereIn('status', [DocumentStatus::Pending, DocumentStatus::Rejected]))->count(),
            $open()->where('status', FileStatus::Review)->count(),
        );
    }
}
