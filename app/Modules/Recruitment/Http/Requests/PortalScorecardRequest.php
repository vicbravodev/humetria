<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Enums\Recommendation;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Support\HiringScope;
use App\Modules\Recruitment\Support\ScorecardData;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * «Enviar mi evaluación» of a boss from the portal, in usted: 1 to 4 by question of the kit, the overall call and their
 * notes. Only someone on that interview gives it (`employee:{uuid}`), of a candidate still in their reach (HiringScope, never a
 * blocked one): anyone else, and an interview of another company,
 * gets a 404 before anything sent is read.
 */
final class PortalScorecardRequest extends FormRequest
{
    private ?Interview $interview = null;

    public function authorize(WorkerSession $session, HiringScope $scope): bool
    {
        $person = $session->current() ?? abort(404);
        $id = $this->route('interview');
        $this->interview = is_string($id) ? Interview::query()->whereKey($id)->whereNull('cancelled_at')
            ->whereIn('id', InterviewInterviewer::query()->select('interview_id')->where('interviewer_key', HiringScope::key($person->employeeId)))
            ->whereIn('application_id', $scope->applications($person->employeeId)->select('id'))->first() : null;

        abort_if($this->interview === null, 404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $asked = KitQuestion::query()->whereIn('interview_kit_id', InterviewKit::query()->select('id')->where('pipeline_stage_id', $this->interview()->pipeline_stage_id))
            ->get(['id'])->mapWithKeys(fn (KitQuestion $question): array => ["scores.{$question->id}" => ['required', 'integer', 'between:1,4']])->all();

        return [
            'scores' => ['array', 'max:30'],
            'scores.*' => ['required', 'integer', 'between:1,4'],
            ...$asked,
            'recommendation' => ['required', Rule::enum(Recommendation::class)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'scores.*.required' => 'Falta calificar esta pregunta.',
            'scores.*.between' => 'Elija un nivel del 1 al 4.',
            'scores.*.integer' => 'Elija un nivel del 1 al 4.',
            'recommendation.required' => 'Diga si lo recomienda para el puesto.',
            'recommendation.enum' => 'Diga si lo recomienda para el puesto.',
        ];
    }

    public function interview(): Interview
    {
        return $this->interview ?? abort(404);
    }

    public function scorecard(): ScorecardData
    {
        $scores = [];

        foreach (array_keys($this->array('scores')) as $question) {
            if (is_string($question)) {
                $scores[$question] = $this->integer("scores.{$question}");
            }
        }

        return new ScorecardData($scores, $this->enum('recommendation', Recommendation::class) ?? abort(422), $this->filled('notes') ? $this->string('notes')->toString() : null);
    }
}
