<?php

declare(strict_types=1);

namespace App\Modules\Compensation\Support;

use App\Modules\Compensation\Contracts\GradeSalaries;
use App\Modules\Compensation\Data\GradeSalaryData;
use App\Modules\Compensation\Models\GradeSalary;
use App\Modules\Organization\Contracts\JobGrades;
use Carbon\CarbonImmutable;

final readonly class EloquentGradeSalaries implements GradeSalaries
{
    public function __construct(private JobGrades $grades) {}

    public function current(string $category, string $level): ?GradeSalaryData
    {
        $grade = $this->grades->findByName($category, $level);

        if ($grade === null) {
            return null;
        }

        $salary = GradeSalary::query()
            ->where('job_grade_id', $grade->id)
            ->where('effective_from', '<=', CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString())
            ->orderByDesc('effective_from')
            ->first(['daily_salary_cents', 'effective_from']);

        return $salary === null ? null : new GradeSalaryData($grade->category, $grade->level, $salary->daily_salary_cents, $salary->effective_from);
    }
}
