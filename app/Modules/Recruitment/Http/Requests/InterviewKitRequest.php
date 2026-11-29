<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\PipelineStage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The kit of an interview stage of a vacancy: its questions in order, each tied to a criterion of that vacancy, with the
 * four anchors of its scale (or none, for the ones it starts with). Writing it is managing vacancies. A stage that is not
 * an interview of this vacancy, or a vacancy of another company, is a 404 before anything sent is read.
 */
final class InterviewKitRequest extends FormRequest
{
    private ?PipelineStage $stage = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('manage-vacancies') !== true) {
            return false;
        }

        $vacancy = $this->route('vacancy');
        $stage = $this->route('stage');
        $this->stage = (is_string($vacancy) && is_string($stage) ? PipelineStage::query()->where('type', StageType::Interview)
            ->where('vacancy_id', $vacancy)->whereKey($stage)->first() : null) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'questions' => ['array', 'max:30'],
            'questions.*.id' => ['nullable', 'uuid'],
            'questions.*.job_criterion_id' => ['required', 'uuid', Rule::in(JobCriterion::query()->where('vacancy_id', $this->stage()->vacancy_id)->pluck('id')->all())],
            'questions.*.text' => ['required', 'string', 'max:500'],
            'questions.*.anchors' => ['nullable', 'array', 'size:4'],
            'questions.*.anchors.*' => ['required', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'questions.*.job_criterion_id.required' => 'Elige qué criterio del perfil evalúa la pregunta.',
            'questions.*.job_criterion_id.in' => 'Elige un criterio del perfil de esta vacante.',
            'questions.*.text.required' => 'Escribe la pregunta.',
            'questions.*.anchors.size' => 'La escala tiene cuatro niveles, cada uno con su ancla.',
            'questions.*.anchors.*.required' => 'Escribe qué significa este nivel.',
        ];
    }

    public function stage(): PipelineStage
    {
        return $this->stage ?? abort(404);
    }

    /** @return list<array{id: string|null, criterionId: string, text: string, anchors: list<string>|null}> */
    public function questions(): array
    {
        return array_map(fn (int|string $index): array => [
            'id' => $this->filled("questions.{$index}.id") ? $this->string("questions.{$index}.id")->toString() : null,
            'criterionId' => $this->string("questions.{$index}.job_criterion_id")->toString(),
            'text' => $this->string("questions.{$index}.text")->toString(),
            'anchors' => $this->filled("questions.{$index}.anchors")
                ? array_map(fn (int|string $level): string => $this->string("questions.{$index}.anchors.{$level}")->toString(), array_keys($this->array("questions.{$index}.anchors")))
                : null,
        ], array_keys($this->array('questions')));
    }
}
