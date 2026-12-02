<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Enums\Recommendation;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Support\ScorecardData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * «Dar mi evaluación» of a member of the panel: 1 to 4 by question of the kit, the overall call and their notes. Only
 * someone on that interview gives it: anyone else, and an interview of another company, gets a 404 before anything sent
 * is read.
 */
final class ScorecardRequest extends FormRequest
{
    private ?Interview $interview = null;

    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->can('review-candidates')) {
            return false;
        }

        $id = $this->route('interview');
        $this->interview = is_string($id) ? Interview::query()->whereKey($id)->whereNull('cancelled_at')->first() : null;

        abort_if($this->interview === null || ! InterviewInterviewer::query()->where('interview_id', $this->interview->id)->where('interviewer_key', "user:{$user->id}")->exists(), 404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Every question of the kit of its stage is asked by name, so a missing one says so next to the others.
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
            'scores.*.between' => 'Elige un nivel del 1 al 4.',
            'scores.*.integer' => 'Elige un nivel del 1 al 4.',
            'recommendation.required' => 'Di si lo recomiendas para el puesto.',
            'recommendation.enum' => 'Di si lo recomiendas para el puesto.',
        ];
    }

    public function interview(): Interview
    {
        return $this->interview ?? abort(404);
    }

    public function interviewerKey(): string
    {
        return 'user:'.($this->user()->id ?? abort(403));
    }

    public function scorecard(): ScorecardData
    {
        $scores = [];

        // A question of a kit is a UUID: a numeric key is none of them, and the action refuses what is left out.
        foreach (array_keys($this->array('scores')) as $question) {
            if (is_string($question)) {
                $scores[$question] = $this->integer("scores.{$question}");
            }
        }

        return new ScorecardData($scores, $this->enum('recommendation', Recommendation::class) ?? abort(422), $this->filled('notes') ? $this->string('notes')->toString() : null);
    }
}
