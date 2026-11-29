<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Models\Application;
use Illuminate\Support\Str;

/** The application a person of the company was last hired from: someone who left and came back has more than one. */
final class HiredApplication
{
    public static function latestOf(string $employeeId): ?Application
    {
        return ! Str::isUuid($employeeId) ? null : Application::query()->where('employee_id', $employeeId)->where('disposition', Disposition::Hired)
            ->orderByDesc('disposed_at')->orderByDesc('id')->first(['id', 'candidate_id', 'vacancy_id']);
    }
}
