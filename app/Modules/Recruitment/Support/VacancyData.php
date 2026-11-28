<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\EmploymentType;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Enums\WorkMode;
use App\Modules\Recruitment\Models\Vacancy;

/**
 * What the editor sends of a vacancy, already checked: the job, its range, its ad, who sees it and its team. The grade comes
 * as its category and level; the pipeline only counts when the vacancy is created.
 */
final readonly class VacancyData
{
    /**
     * @param  list<string>  $interviewerIds  'user:{id}' or 'employee:{uuid}'
     * @param  list<string>  $dailyTasks
     * @param  list<string>  $benefits
     * @param  list<array{title: string, time: string}>  $extraSteps
     */
    public function __construct(
        public string $title,
        public ?string $jobCategory,
        public ?string $jobLevel,
        public ?string $workCenterId,
        public ?string $area,
        public ?WorkMode $workMode,
        public ?EmploymentType $employmentType,
        public ?int $salaryMinCents,
        public ?int $salaryMaxCents,
        public ?string $salaryUnit,
        public ?string $description,
        public VacancyAudience $audience,
        public int $openingsCount,
        public ?string $pipelineTemplateId,
        public ?string $hiringManagerEmployeeId,
        public array $interviewerIds,
        public bool $aiEnabled,
        public ?string $schedule = null,
        public ?string $contractType = null,
        public ?int $probationDays = null,
        public array $dailyTasks = [],
        public array $benefits = [],
        public ?string $reportsTo = null,
        public ?int $teamSize = null,
        public array $extraSteps = [],
    ) {}

    /**
     * The columns of the vacancy it fills, the same on creating and on changing it.
     *
     * @return array<model-property<Vacancy>, mixed>
     */
    public function columns(): array
    {
        return [
            'title' => $this->title,
            'job_category' => $this->jobCategory,
            'job_level' => $this->jobLevel,
            'work_center_id' => $this->workCenterId,
            'area' => $this->area,
            'work_mode' => $this->workMode,
            'employment_type' => $this->employmentType,
            'salary_min_cents' => $this->salaryMinCents,
            'salary_max_cents' => $this->salaryMaxCents,
            'salary_unit' => $this->salaryUnit,
            'description' => $this->description,
            'audience' => $this->audience,
            'ai_enabled' => $this->aiEnabled,
            'schedule' => $this->schedule,
            'contract_type' => $this->contractType,
            'probation_days' => $this->probationDays,
            'daily_tasks' => $this->dailyTasks,
            'benefits' => $this->benefits,
            'reports_to' => $this->reportsTo,
            'team_size' => $this->teamSize,
            'extra_steps' => $this->extraSteps,
        ];
    }
}
