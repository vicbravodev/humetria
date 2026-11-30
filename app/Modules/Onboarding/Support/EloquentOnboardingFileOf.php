<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Onboarding\Contracts\OnboardingFileOf;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Models\OnboardingFile;

final readonly class EloquentOnboardingFileOf implements OnboardingFileOf
{
    public function employee(string $employeeId): ?string
    {
        $id = OnboardingFile::query()->where('employee_id', $employeeId)->where('status', '<>', FileStatus::Cancelled)->latest()->value('id');

        return is_string($id) ? $id : null;
    }
}
