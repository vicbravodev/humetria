<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Models\Requisition;

/**
 * What a manager asks for, already checked: the job and its grade, where, how many, why (new or replacing someone), the
 * range and the justification RH reads.
 */
final readonly class RequisitionData
{
    public function __construct(
        public string $jobTitle,
        public ?string $jobCategory,
        public ?string $jobLevel,
        public string $workCenterId,
        public ?string $area,
        public int $openingsCount,
        public string $reason,
        public ?string $replacesEmployeeId,
        public ?int $salaryMinCents,
        public ?int $salaryMaxCents,
        public ?string $salaryUnit,
        public string $justification,
    ) {}

    /**
     * @return array<model-property<Requisition>, mixed>
     */
    public function columns(): array
    {
        return [
            'job_title' => $this->jobTitle,
            'job_category' => $this->jobCategory,
            'job_level' => $this->jobLevel,
            'work_center_id' => $this->workCenterId,
            'area' => $this->area,
            'openings_count' => $this->openingsCount,
            'reason' => $this->reason,
            'replaces_employee_id' => $this->replacesEmployeeId,
            'salary_min_cents' => $this->salaryMinCents,
            'salary_max_cents' => $this->salaryMaxCents,
            'salary_unit' => $this->salaryUnit,
            'justification' => $this->justification,
        ];
    }
}
