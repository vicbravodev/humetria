<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Support\InterviewData;
use App\Modules\Recruitment\Support\InterviewSlot;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * «Agendar entrevista» of an application (its stage, who interviews, when and where) or a new time for an interview (when
 * and where only). The day and the hours come in the company's clock and are kept in UTC; it must still be to come. It is
 * reviewing candidates; an application or an interview of another company is a 404 before anything sent is read.
 */
final class InterviewRequest extends FormRequest
{
    private ?Application $application = null;

    private ?Interview $interview = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('review-candidates') !== true) {
            return false;
        }

        $application = $this->route('application');
        $interview = $this->route('interview');
        $this->application = is_string($application) ? Application::query()->whereKey($application)->first() ?? abort(404) : null;
        $this->interview = is_string($interview) ? Interview::query()->whereKey($interview)->first() ?? abort(404) : null;

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'starts' => ['required', 'date_format:H:i'],
            'ends' => ['required', 'date_format:H:i'],
            'location' => ['nullable', 'string', 'max:255', 'required_without:meeting_url'],
            'meeting_url' => ['nullable', 'url:https,http', 'max:500'],
            ...($this->application === null ? [] : [
                'stage_id' => ['required', 'uuid'],
                'interviewers' => ['required', 'array', 'max:10'],
                'interviewers.*' => ['required', 'string', 'max:60'],
            ]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'location.required_without' => 'Escribe dónde es la entrevista o el enlace para entrar.',
            'meeting_url.url' => 'Escribe un enlace completo, que empiece con https://.',
            'stage_id.required' => 'Elige la etapa de la entrevista.',
            'interviewers.required' => 'Elige quién entrevista.',
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['date', 'starts', 'ends'])) {
                return;
            }

            $slot = $this->slot();

            if ($slot->startsAt->lessThanOrEqualTo(CarbonImmutable::now())) {
                $validator->errors()->add('starts', 'Elige una fecha y hora que aún no pasen.');
            } elseif ($slot->endsAt->lessThanOrEqualTo($slot->startsAt)) {
                $validator->errors()->add('ends', 'La entrevista debe terminar después de empezar.');
            }
        }];
    }

    public function application(): Application
    {
        return $this->application ?? abort(404);
    }

    public function interview(): Interview
    {
        return $this->interview ?? abort(404);
    }

    public function slot(): InterviewSlot
    {
        $at = fn (string $time): CarbonImmutable => CarbonImmutable::createFromFormat('Y-m-d H:i', $this->string('date')->toString().' '.$this->string($time)->toString(), config()->string('app.display_timezone'))?->utc()
            ?? abort(422);

        return new InterviewSlot($at('starts'), $at('ends'), $this->filled('location') ? $this->string('location')->toString() : null, $this->filled('meeting_url') ? $this->string('meeting_url')->toString() : null);
    }

    public function interviewData(): InterviewData
    {
        return new InterviewData($this->string('stage_id')->toString(), $this->slot(), array_values(array_filter($this->array('interviewers'), is_string(...))));
    }
}
