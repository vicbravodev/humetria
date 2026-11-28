<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Organization\Contracts\JobGrades;
use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\EmploymentType;
use App\Modules\Recruitment\Enums\QuestionType;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Enums\VacancyOrigin;
use App\Modules\Recruitment\Enums\WorkMode;
use App\Modules\Recruitment\Models\PipelineTemplate;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\VacancyData;
use App\Modules\Recruitment\Support\VacancyTeam;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Everything the editor of a vacancy sends: the job, its range, its profile and its criteria, its questions, its team and
 * who sees it; and whether to publish it once saved. The lists of the ad come trimmed and without empty items.
 */
final class VacancyRequest extends FormRequest
{
    public const array CONTRACT_TYPES = ['indefinite', 'fixed_term', 'specific_work', 'seasonal', 'initial_training'];

    /** Whoever may not manage vacancies gets a 403, and a vacancy of another company a 404, before anything validates. */
    public function authorize(): bool
    {
        if ($this->user()?->can('manage-vacancies') !== true) {
            return false;
        }

        $id = $this->route('vacancy');

        if (is_string($id)) {
            Vacancy::query()->findOrFail($id);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $team = resolve(VacancyTeam::class);

        return [
            'title' => ['required', 'string', 'max:160'],
            'job_grade_id' => ['nullable', 'uuid', $this->foundBy(fn (string $id): bool => resolve(JobGrades::class)->find($id) !== null, 'Elige un nivel de la lista.')],
            'work_center_id' => ['nullable', 'uuid', $this->foundBy(fn (string $id): bool => resolve(WorkCenters::class)->findActive($id) !== null, 'Elige un centro de trabajo de la lista.')],
            'area' => ['nullable', 'string', 'max:160'],
            'work_mode' => ['nullable', Rule::enum(WorkMode::class)],
            'employment_type' => ['nullable', Rule::enum(EmploymentType::class)],
            'openings_count' => [$this->locked() ? 'nullable' : 'required', 'integer', 'min:1', 'max:100'],
            'salary_min' => ['nullable', 'required_with:salary_max', 'numeric', 'min:1', 'max:10000000'],
            'salary_max' => ['nullable', 'required_with:salary_min', 'numeric', 'gte:salary_min', 'max:10000000'],
            'salary_unit' => ['nullable', 'required_with:salary_min', Rule::in(['MONTH', 'DAY', 'HOUR'])],
            'description' => ['nullable', 'string', 'max:5000'],
            'audience' => ['required', Rule::enum(VacancyAudience::class)],
            'pipeline_template_id' => ['nullable', 'uuid', $this->foundBy(fn (string $id): bool => PipelineTemplate::query()->whereKey($id)->exists(), 'Elige un proceso de la lista.')],
            'hiring_manager_employee_id' => ['nullable', 'uuid', Rule::in(array_column($team->hiringManagers(), 'value'))],
            'interviewers' => ['array', 'max:20'],
            'interviewers.*' => ['string', Rule::in(array_column($team->interviewers(), 'value'))],
            'ai_enabled' => ['boolean'],
            'schedule' => ['nullable', 'string', 'max:120'],
            'contract_type' => ['nullable', Rule::in(self::CONTRACT_TYPES)],
            'probation_days' => ['nullable', 'integer', 'min:0', 'max:180'],
            'daily_tasks' => ['array', 'max:10'],
            'daily_tasks.*' => ['string', 'max:200'],
            'benefits' => ['array', 'max:12'],
            'benefits.*' => ['string', 'max:120'],
            'reports_to' => ['nullable', 'string', 'max:120'],
            'team_size' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'extra_steps' => ['array', 'max:6'],
            'extra_steps.*.title' => ['required', 'string', 'max:80'],
            'extra_steps.*.time' => ['nullable', 'string', 'max:40'],
            'criteria' => ['array', 'max:30'],
            'criteria.*.id' => ['nullable', 'uuid'],
            'criteria.*.text' => ['required', 'string', 'max:300'],
            'criteria.*.kind' => ['required', Rule::enum(CriterionKind::class)],
            'questions' => ['array', 'max:20'],
            'questions.*.id' => ['nullable', 'uuid'],
            'questions.*.text' => ['required', 'string', 'max:300'],
            'questions.*.type' => ['required', Rule::enum(QuestionType::class)],
            'questions.*.options' => ['nullable', 'required_if:questions.*.type,choice', 'array', 'min:2', 'max:10'],
            'questions.*.options.*' => ['string', 'max:120'],
            'questions.*.knockout' => ['boolean'],
            'questions.*.knockout_answer' => ['nullable', 'array'],
            'questions.*.knockout_answer.*' => ['string'],
            'publish' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'salary_max.gte' => 'El salario «hasta» no puede ser menor que «desde».',
            'hiring_manager_employee_id.in' => 'Elige a alguien marcado como jefe que contrata.',
            'interviewers.*.in' => 'Elige entrevistadores de la lista.',
            'daily_tasks.max' => 'Escribe como máximo 10 tareas.',
            'benefits.max' => 'Escribe como máximo 12 prestaciones.',
            'criteria.*.text.required' => 'Escribe el criterio.',
            'questions.*.text.required' => 'Escribe la pregunta.',
            'questions.*.options.required_if' => 'Una pregunta de opción necesita al menos dos opciones.',
            'extra_steps.*.title.required' => 'Escribe el nombre del paso.',
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->array('questions') as $index => $question) {
                if (! is_array($question) || ! filter_var($question['knockout'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    continue;
                }

                $answers = match ($question['type'] ?? null) {
                    QuestionType::YesNo->value => ['yes', 'no'],
                    QuestionType::Choice->value => self::items(is_array($question['options'] ?? null) ? $question['options'] : []),
                    default => null,
                };
                $chosen = self::items(is_array($question['knockout_answer'] ?? null) ? $question['knockout_answer'] : []);

                if ($answers === null) {
                    $validator->errors()->add("questions.{$index}.knockout", 'Solo una pregunta de sí o no, o de opción, puede ser eliminatoria.');
                } elseif ($chosen === [] || array_diff($chosen, $answers) !== []) {
                    $validator->errors()->add("questions.{$index}.knockout_answer", 'Elige qué respuestas de la pregunta pasan.');
                }
            }
        }];
    }

    public function publish(): bool
    {
        return $this->boolean('publish');
    }

    public function vacancy(): VacancyData
    {
        $grade = $this->filled('job_grade_id') ? resolve(JobGrades::class)->find($this->string('job_grade_id')->toString()) : null;

        return new VacancyData(
            title: $this->string('title')->toString(),
            jobCategory: $grade?->category,
            jobLevel: $grade?->level,
            workCenterId: $this->filled('work_center_id') ? $this->string('work_center_id')->toString() : null,
            area: $this->optional('area'),
            workMode: $this->enum('work_mode', WorkMode::class),
            employmentType: $this->enum('employment_type', EmploymentType::class),
            salaryMinCents: $this->centsOf('salary_min'),
            salaryMaxCents: $this->centsOf('salary_max'),
            salaryUnit: $this->optional('salary_unit'),
            description: $this->optional('description'),
            audience: $this->enum('audience', VacancyAudience::class) ?? VacancyAudience::External,
            openingsCount: $this->integer('openings_count', 1),
            pipelineTemplateId: $this->optional('pipeline_template_id'),
            hiringManagerEmployeeId: $this->optional('hiring_manager_employee_id'),
            interviewerIds: $this->stringList('interviewers'),
            aiEnabled: $this->boolean('ai_enabled'),
            schedule: $this->optional('schedule'),
            contractType: $this->optional('contract_type'),
            probationDays: $this->filled('probation_days') ? $this->integer('probation_days') : null,
            dailyTasks: $this->stringList('daily_tasks'),
            benefits: $this->stringList('benefits'),
            reportsTo: $this->optional('reports_to'),
            teamSize: $this->filled('team_size') ? $this->integer('team_size') : null,
            extraSteps: array_map(fn (int|string $index): array => [
                'title' => $this->string("extra_steps.{$index}.title")->toString(),
                'time' => $this->string("extra_steps.{$index}.time")->toString(),
            ], array_keys($this->array('extra_steps'))),
        );
    }

    /** @return list<array{id: string|null, text: string, kind: CriterionKind}> */
    public function criteria(): array
    {
        return array_map(fn (int|string $index): array => [
            'id' => $this->optional("criteria.{$index}.id"),
            'text' => $this->string("criteria.{$index}.text")->toString(),
            'kind' => CriterionKind::from($this->string("criteria.{$index}.kind")->toString()),
        ], array_keys($this->array('criteria')));
    }

    /** @return list<array{id: string|null, text: string, type: QuestionType, options: list<string>|null, knockout: bool, knockoutAnswer: list<string>|null}> */
    public function questions(): array
    {
        return array_map(function (int|string $index): array {
            $type = QuestionType::from($this->string("questions.{$index}.type")->toString());

            return [
                'id' => $this->optional("questions.{$index}.id"),
                'text' => $this->string("questions.{$index}.text")->toString(),
                'type' => $type,
                'options' => $type === QuestionType::Choice ? $this->stringList("questions.{$index}.options") : null,
                'knockout' => $this->boolean("questions.{$index}.knockout"),
                'knockoutAnswer' => $this->has("questions.{$index}.knockout_answer") ? $this->stringList("questions.{$index}.knockout_answer") : null,
            ];
        }, array_keys($this->array('questions')));
    }

    /** The lists of the ad and of the questions come trimmed, and an empty item is no item. */
    protected function prepareForValidation(): void
    {
        $steps = array_values(array_filter(array_map(fn (mixed $step): array => [
            'title' => self::trimmed(is_array($step) ? $step['title'] ?? null : null),
            'time' => self::trimmed(is_array($step) ? $step['time'] ?? null : null),
        ], $this->array('extra_steps')), fn (array $step): bool => $step['title'] !== '' || $step['time'] !== ''));

        $this->merge([
            'daily_tasks' => self::items($this->array('daily_tasks')),
            'benefits' => self::items($this->array('benefits')),
            'extra_steps' => $steps,
            'questions' => array_map(fn (mixed $question): mixed => is_array($question) && is_array($question['options'] ?? null)
                ? [...$question, 'options' => self::items($question['options'])] : $question, $this->array('questions')),
        ]);
    }

    /**
     * @param  array<mixed>  $items
     * @return list<string>
     */
    private static function items(array $items): array
    {
        return array_values(array_filter(array_map(self::trimmed(...), $items), fn (string $item): bool => $item !== ''));
    }

    private static function trimmed(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    /** A vacancy born of a requisition, whose grade, openings and range are fixed and come disabled. */
    private function locked(): bool
    {
        $id = $this->route('vacancy');

        return is_string($id) && Vacancy::query()->whereKey($id)->where('origin', VacancyOrigin::Requisition)->exists();
    }

    /**
     * A rule that refuses an id the lookup does not find in the company.
     *
     * @param  Closure(string): bool  $found
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private function foundBy(Closure $found, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($found, $message): void {
            if (is_string($value) && ! $found($value)) {
                $fail($message);
            }
        };
    }

    private function optional(string $key): ?string
    {
        return $this->filled($key) ? $this->string($key)->toString() : null;
    }

    private function centsOf(string $key): ?int
    {
        return $this->filled($key) ? (int) round($this->float($key) * 100) : null;
    }

    /** @return list<string> */
    private function stringList(string $key): array
    {
        return array_values(array_filter($this->array($key), is_string(...)));
    }
}
