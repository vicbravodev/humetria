<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Compensation\Contracts\GradeSalaries;
use App\Modules\Recruitment\Enums\VacancyOrigin;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\PipelineTemplate;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyOpening;
use App\Modules\Recruitment\Support\VacancyData;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CompanyModules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * A new vacancy of RH, as a draft: its address from its title (with the next free number when another vacancy has it), the
 * stages of the chosen pipeline (the default one when none), one row per opening and its team. Without a range typed, and
 * with Compensación on, the range is the daily salary its grade has in the tabulator today; RH can change it.
 */
final readonly class CreateVacancy
{
    public function __construct(
        private Companies $companies,
        private CompanyModules $modules,
        private GradeSalaries $salaries,
        private SetVacancyTeam $team,
    ) {}

    public function handle(VacancyData $data, int $by): Vacancy
    {
        $tenantId = $this->companies->current()->id;

        return DB::transaction(function () use ($data, $by, $tenantId): Vacancy {
            $vacancy = Vacancy::query()->create([
                ...$data->columns(),
                ...$this->tabulatorRange($data, $tenantId),
                'tenant_id' => $tenantId,
                'slug' => $this->freeSlug($data->title),
                'status' => VacancyStatus::Draft,
                'origin' => VacancyOrigin::Hr,
            ]);
            $this->copyStages($vacancy, $data->pipelineTemplateId);
            $now = now();
            VacancyOpening::query()->insert(array_map(fn (): array => [
                'id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'vacancy_id' => $vacancy->id, 'status' => 'open', 'created_at' => $now, 'updated_at' => $now,
            ], range(1, $data->openingsCount)));
            $this->team->handle($vacancy, $data->hiringManagerEmployeeId, $data->interviewerIds);

            Log::info('recruitment.vacancy_created', ['vacancy_id' => $vacancy->id, 'by' => $by]);

            return $vacancy;
        });
    }

    /**
     * The range the tabulator gives, when RH typed none and the company has Compensación.
     *
     * @return array<model-property<Vacancy>, int|string>
     */
    private function tabulatorRange(VacancyData $data, string $tenantId): array
    {
        if ($data->salaryMinCents !== null || $data->salaryMaxCents !== null || $data->jobCategory === null || $data->jobLevel === null
            || ! $this->modules->enabled($tenantId, 'compensation')) {
            return [];
        }

        $salary = $this->salaries->current($data->jobCategory, $data->jobLevel);

        return $salary === null ? [] : ['salary_min_cents' => $salary->dailySalaryCents, 'salary_max_cents' => $salary->dailySalaryCents, 'salary_unit' => 'DAY'];
    }

    /** The title as an address; when another vacancy of the company has it, the first number from 2 on that is free. */
    private function freeSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 170, '');
        $base = $base === '' ? 'vacante' : $base;
        $taken = Vacancy::query()->where('slug', $base)->orWhere('slug', 'like', addcslashes($base, '\\%_').'-%')->pluck('slug')->all();
        $slug = $base;

        for ($n = 2; in_array($slug, $taken, true); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /** The vacancy keeps its own copy: changing the template later leaves it as it is. */
    private function copyStages(Vacancy $vacancy, ?string $templateId): void
    {
        $template = $templateId === null
            ? PipelineTemplate::query()->where('is_default', true)->sole()
            : PipelineTemplate::query()->findOrFail($templateId);
        $now = now();

        PipelineStage::query()->insert(PipelineStage::query()->where('pipeline_template_id', $template->id)->orderBy('position')->get()
            ->map(fn (PipelineStage $stage): array => [
                'id' => (string) Str::uuid(), 'tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'name' => $stage->name, 'type' => $stage->type->value,
                'position' => $stage->position, 'notify_candidate' => $stage->notify_candidate, 'created_at' => $now, 'updated_at' => $now,
            ])->all());
    }
}
