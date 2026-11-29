<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Concerns\SearchesText;
use App\Modules\Recruitment\Enums\EmploymentType;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Enums\VacancyOrigin;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Enums\WorkMode;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\VacancyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The job the company recruits for, with its public slug. A draft may lack most of its fields; it takes applications
 * only while open.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $title
 * @property string $slug
 * @property string|null $job_category
 * @property string|null $job_level
 * @property string|null $work_center_id
 * @property string|null $area
 * @property WorkMode|null $work_mode
 * @property EmploymentType|null $employment_type
 * @property int|null $salary_min_cents
 * @property int|null $salary_max_cents
 * @property string|null $salary_unit
 * @property string|null $description
 * @property VacancyAudience $audience
 * @property VacancyStatus $status
 * @property VacancyOrigin $origin
 * @property string|null $requisition_id
 * @property string|null $hiring_manager_employee_id
 * @property bool $ai_enabled
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $closed_at
 * @property string|null $close_reason
 * @property string|null $schedule
 * @property string|null $contract_type
 * @property int|null $probation_days
 * @property list<string> $daily_tasks
 * @property list<string> $benefits
 * @property string|null $reports_to
 * @property int|null $team_size
 * @property list<array{title: string, time: string}> $extra_steps
 * @property array{analyzed_at: string, findings: list<array{phrase: string|null, message: string, criterion_id?: string|null, suggestion?: string|null}>}|null $ai_analysis the last «Analizar vacante»
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'title', 'slug', 'job_category', 'job_level', 'work_center_id', 'area', 'work_mode', 'employment_type', 'salary_min_cents', 'salary_max_cents', 'salary_unit', 'description', 'audience', 'status', 'origin', 'requisition_id', 'hiring_manager_employee_id', 'ai_enabled', 'published_at', 'closed_at', 'close_reason', 'schedule', 'contract_type', 'probation_days', 'daily_tasks', 'benefits', 'reports_to', 'team_size', 'extra_steps', 'ai_analysis'])]
#[Table('vacancies')]
#[UseFactory(VacancyFactory::class)]
final class Vacancy extends Model
{
    /** @use HasFactory<VacancyFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, SearchesText;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_mode' => WorkMode::class,
            'employment_type' => EmploymentType::class,
            'salary_min_cents' => 'integer',
            'salary_max_cents' => 'integer',
            'audience' => VacancyAudience::class,
            'status' => VacancyStatus::class,
            'origin' => VacancyOrigin::class,
            'ai_enabled' => 'boolean',
            'published_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'probation_days' => 'integer',
            'daily_tasks' => 'array',
            'benefits' => 'array',
            'team_size' => 'integer',
            'extra_steps' => 'array',
            'ai_analysis' => 'array',
        ];
    }
}
