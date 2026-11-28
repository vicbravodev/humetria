<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Assistant\Contracts\AiAccess;
use App\Modules\Compensation\Contracts\GradeSalaries;
use App\Modules\Organization\Contracts\JobGrades;
use App\Modules\Recruitment\Actions\SaveInterviewKit;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\VacancyOrigin;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\PipelineTemplate;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyInterviewer;
use App\Modules\Recruitment\Models\VacancyOpening;
use App\Modules\Recruitment\Models\VacancyQuestion;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Carbon\CarbonImmutable;

/**
 * The editor of a vacancy, new or being changed: what it has, the pipelines to start from, who may be on its team, the
 * statement every ad carries, the kit of each of its interview stages and, with Compensación on, what the tabulator pays
 * its grade.
 */
final readonly class VacancyEditorPage
{
    public function __construct(
        private Companies $companies,
        private CompanyModules $modules,
        private GradeSalaries $salaries,
        private JobGrades $grades,
        private WorkCenters $workCenters,
        private VacancyTeam $team,
        private AiAccess $ai,
        private VacancyText $text,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function show(?Vacancy $vacancy, RecruitmentSetting $setting): array
    {
        $company = $this->companies->current();

        return [
            'vacancy' => $vacancy === null ? null : $this->vacancy($vacancy),
            'criteria' => $vacancy === null ? [] : JobCriterion::query()->where('vacancy_id', $vacancy->id)->orderBy('position')->get()
                ->map(fn (JobCriterion $criterion): array => ['id' => $criterion->id, 'text' => $criterion->text, 'kind' => $criterion->kind->value])->all(),
            'questions' => $vacancy === null ? [] : VacancyQuestion::query()->where('vacancy_id', $vacancy->id)->orderBy('position')->get()
                ->map(fn (VacancyQuestion $question): array => [
                    'id' => $question->id, 'text' => $question->text, 'type' => $question->type->value, 'options' => $question->options ?? [],
                    'knockout' => $question->knockout, 'knockoutAnswer' => is_array($question->knockout_answer) ? array_values(array_filter($question->knockout_answer, is_string(...))) : [],
                ])->all(),
            'templates' => PipelineTemplate::query()->orderByDesc('is_default')->orderBy('name')->get()
                ->map(fn (PipelineTemplate $template): array => ['value' => $template->id, 'label' => $template->name])->all(),
            'hiringManagers' => $this->team->hiringManagers(),
            'interviewers' => $this->team->interviewers(),
            'statement' => $setting->non_discrimination_statement,
            'careersUrl' => url("empleos/{$company->slug}"),
            'tabulator' => $vacancy === null ? null : $this->tabulator($vacancy, $company->id),
            'aiAvailable' => $setting->ai_enabled && $this->ai->available(),
            'analysis' => $vacancy === null ? null : $this->analysis($vacancy),
            'kits' => $vacancy === null ? [] : $this->kits($vacancy),
            'defaultAnchors' => SaveInterviewKit::DEFAULT_ANCHORS,
        ];
    }

    /**
     * The last «Analizar vacante»: when, in the company's clock, and each finding with whether its phrase is gone from
     * the vacancy (a gap has no phrase, and stays until the next analysis).
     *
     * @return array{analyzedAt: string, findings: list<array{phrase: string|null, message: string, criterionId: string|null, suggestion: string|null, addressed: bool}>}|null
     */
    private function analysis(Vacancy $vacancy): ?array
    {
        if ($vacancy->ai_analysis === null) {
            return null;
        }

        $written = $this->text->written($vacancy);

        return [
            'analyzedAt' => CarbonImmutable::parse($vacancy->ai_analysis['analyzed_at'])->setTimezone(config()->string('app.display_timezone'))->translatedFormat('j \\d\\e F \\d\\e Y, H:i'),
            'findings' => array_map(fn (array $finding): array => [
                'phrase' => $finding['phrase'], 'message' => $finding['message'],
                'criterionId' => $finding['criterion_id'] ?? null, 'suggestion' => $finding['suggestion'] ?? null,
                'addressed' => $finding['phrase'] !== null && ! LiteralText::found($written, $finding['phrase'], caseless: true),
            ], $vacancy->ai_analysis['findings']),
        ];
    }

    /**
     * Each interview stage of the vacancy, in order, with the questions of its kit (none until RH writes them) and whether
     * it is fixed by a scorecard already sent.
     *
     * @return list<array{stageId: string, stage: string, locked: bool, questions: list<array{id: string, criterionId: string, text: string, anchors: list<string>}>}>
     */
    private function kits(Vacancy $vacancy): array
    {
        $stages = PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', StageType::Interview)->orderBy('position')->get(['id', 'name']);
        $kits = InterviewKit::query()->whereIn('pipeline_stage_id', $stages->pluck('id')->all())->get(['id', 'pipeline_stage_id']);
        $questions = KitQuestion::query()->whereIn('interview_kit_id', $kits->pluck('id')->all())->orderBy('position')->get(['id', 'interview_kit_id', 'job_criterion_id', 'text', 'anchors']);

        return array_values($stages->map(fn (PipelineStage $stage): array => [
            'stageId' => $stage->id,
            'stage' => $stage->name,
            'locked' => SaveInterviewKit::locked($stage->id),
            'questions' => array_values($questions->where('interview_kit_id', $kits->firstWhere('pipeline_stage_id', $stage->id)?->id)->map(fn (KitQuestion $question): array => [
                'id' => $question->id, 'criterionId' => $question->job_criterion_id, 'text' => $question->text, 'anchors' => $question->anchors,
            ])->all()),
        ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function vacancy(Vacancy $vacancy): array
    {
        $grade = $vacancy->job_category === null || $vacancy->job_level === null ? null : $this->grades->findByName($vacancy->job_category, $vacancy->job_level);
        $center = $vacancy->work_center_id === null ? null : $this->workCenters->findActive($vacancy->work_center_id);

        return [
            'id' => $vacancy->id,
            'title' => $vacancy->title,
            'slug' => $vacancy->slug,
            'status' => $vacancy->status->value,
            'locked' => $vacancy->origin === VacancyOrigin::Requisition,
            'jobGrade' => $grade === null ? null : ['value' => $grade->id, 'label' => "{$grade->category} · {$grade->level}"],
            'workCenter' => $center === null ? null : ['value' => $center->id, 'label' => $center->name],
            'area' => $vacancy->area,
            'workMode' => $vacancy->work_mode?->value,
            'employmentType' => $vacancy->employment_type?->value,
            'openingsCount' => VacancyOpening::query()->where('vacancy_id', $vacancy->id)->where('status', '!=', 'cancelled')->count(),
            'salaryMin' => $vacancy->salary_min_cents === null ? null : $vacancy->salary_min_cents / 100,
            'salaryMax' => $vacancy->salary_max_cents === null ? null : $vacancy->salary_max_cents / 100,
            'salaryUnit' => $vacancy->salary_unit,
            'description' => $vacancy->description,
            'audience' => $vacancy->audience->value,
            'aiEnabled' => $vacancy->ai_enabled,
            'hiringManagerEmployeeId' => $vacancy->hiring_manager_employee_id,
            'interviewers' => VacancyInterviewer::query()->where('vacancy_id', $vacancy->id)->orderBy('created_at')->pluck('interviewer_key')->all(),
            'schedule' => $vacancy->schedule,
            'contractType' => $vacancy->contract_type,
            'probationDays' => $vacancy->probation_days,
            'dailyTasks' => $vacancy->daily_tasks,
            'benefits' => $vacancy->benefits,
            'reportsTo' => $vacancy->reports_to,
            'teamSize' => $vacancy->team_size,
            'extraSteps' => $vacancy->extra_steps,
        ];
    }

    /**
     * What the tabulator pays the grade of the vacancy a day, with Compensación on; null otherwise.
     *
     * @return array{dailySalary: int|float, grade: string}|null
     */
    private function tabulator(Vacancy $vacancy, string $tenantId): ?array
    {
        if ($vacancy->job_category === null || $vacancy->job_level === null || ! $this->modules->enabled($tenantId, 'compensation')) {
            return null;
        }

        $salary = $this->salaries->current($vacancy->job_category, $vacancy->job_level);

        return $salary === null ? null : ['dailySalary' => $salary->dailySalaryCents / 100, 'grade' => "{$vacancy->job_category} · {$vacancy->job_level}"];
    }
}
