<?php

declare(strict_types=1);

use App\Modules\Compensation\Contracts\GradeSalaries;
use App\Modules\Compensation\Models\GradeSalary;
use App\Modules\Compensation\Support\EloquentGradeSalaries;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Tenancy\Models\Tenant;

mutates(EloquentGradeSalaries::class);

beforeEach(function (): void {
    // 2026-11-05 03:00 UTC is still 2026-11-04 in Mexico City: "today" is the company's date, not UTC's.
    $this->travelTo('2026-11-05 03:00:00');
    $this->tenant = Tenant::factory()->create();
    $this->grade = JobGrade::factory()->create(['tenant_id' => $this->tenant->id, 'category' => 'Operador', 'level' => 'A']);
    $this->salaries = resolve(GradeSalaries::class);
});

function salaryOf(JobGrade $grade, int $cents, string $from): void
{
    GradeSalary::factory()->create(['tenant_id' => $grade->tenant_id, 'job_grade_id' => $grade->id, 'daily_salary_cents' => $cents, 'effective_from' => $from]);
}

it('returns the latest effective salary not in the future', function (): void {
    salaryOf($this->grade, 40_000, '2025-01-01');
    salaryOf($this->grade, 45_000, '2026-11-04');
    salaryOf($this->grade, 50_000, '2026-11-05');
    workIn($this->tenant);

    $current = $this->salaries->current('Operador', 'A');

    expect($current?->dailySalaryCents)->toBe(45_000)
        ->and($current?->effectiveFrom->toDateString())->toBe('2026-11-04');
});

it('matches category and level case-insensitively', function (): void {
    salaryOf($this->grade, 45_000, '2026-01-01');
    workIn($this->tenant);

    expect($this->salaries->current(' operador ', 'a')?->dailySalaryCents)->toBe(45_000);
});

it('null when the grade has no salary or does not exist', function (): void {
    salaryOf($this->grade, 50_000, '2026-12-01');
    workIn($this->tenant);

    expect($this->salaries->current('Operador', 'A'))->toBeNull()
        ->and($this->salaries->current('Soldador', 'B'))->toBeNull();
});

it('null for another company\'s grade', function (): void {
    $foreign = JobGrade::factory()->create(['category' => 'Soldador', 'level' => 'B']);
    salaryOf($foreign, 60_000, '2026-01-01');
    workIn($this->tenant);

    expect($this->salaries->current('Soldador', 'B'))->toBeNull();
});
