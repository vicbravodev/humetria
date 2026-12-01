<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Enums\QuestionType;
use App\Modules\Recruitment\Http\Middleware\GuardApplication;
use App\Modules\Recruitment\Models\VacancyQuestion;
use App\Modules\Recruitment\Support\ApplicantData;
use App\Modules\Recruitment\Support\ApplicationTicket;
use App\Modules\Recruitment\Support\PublicVacancies;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * What a person sends from the public page of a vacancy. Anyone may: there is nobody to authorize. Only the fields of the
 * form are read; whatever else comes (an age, a photo) is ignored and never stored. Errors say what is wrong, never what
 * was written.
 */
final class ApplyRequest extends FormRequest
{
    private const string PICK_ONE = 'Elija una de las opciones.';

    private const string STALE_PAGE = 'La página se abrió hace demasiado o demasiado poco. Recargue la página e inténtelo de nuevo.';

    /** @var Collection<int, VacancyQuestion>|null */
    private ?Collection $questions = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'ticket' => ['required', 'string', $this->isGoodTicket(...)],
            'name' => ['required', 'string', 'max:150', 'regex:/\S/u'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'mobile' => ['nullable', 'string', new PhoneNumber],
            'cv' => ['required', 'file', 'max:'.(10 * 1024)],
            'source_id' => ['nullable', 'bail', 'uuid', $this->isPublicSource(...)],
            'answers' => ['nullable', 'array'],
            'consent_process' => ['accepted'],
            'talent_pool' => ['nullable', 'boolean'],
            'opposes_ai' => ['nullable', 'boolean'],
            'consent_whatsapp' => ['nullable', 'boolean'],
        ];

        foreach ($this->questions() as $question) {
            $rules["answers.{$question->id}"] = match ($question->type) {
                QuestionType::YesNo => ['required', 'in:yes,no'],
                QuestionType::Choice => ['required', 'string', Rule::in($question->options ?? [])],
                QuestionType::Text => ['nullable', 'string', 'max:2000'],
                QuestionType::File => ['nullable', 'file', 'max:'.(10 * 1024)],
            };
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ticket.required' => self::STALE_PAGE,
            'cv.required' => 'Suba su CV en PDF o Word.',
            'cv.max' => 'El archivo debe pesar como máximo 10 MB.',
            'source_id.uuid' => self::PICK_ONE,
            'consent_process.accepted' => 'Para postularse, acepte que usen sus datos para este proceso de selección.',
            'answers.*.required' => 'Conteste esta pregunta.',
            'answers.*.in' => self::PICK_ONE,
        ];
    }

    protected function prepareForValidation(): void
    {
        $mobile = trim($this->string('mobile')->toString());

        $this->merge([
            'name' => trim($this->string('name')->toString()),
            'email' => mb_strtolower(trim($this->string('email')->toString())),
            'mobile' => $mobile === '' ? null : (PhoneNumber::e164($mobile) ?? $mobile),
        ]);
    }

    public function applicant(): ApplicantData
    {
        $answers = [];
        $attachments = [];

        foreach ($this->questions() as $question) {
            $value = $this->input("answers.{$question->id}");
            $file = $this->file("answers.{$question->id}");

            if ($question->type === QuestionType::File) {
                if ($file instanceof UploadedFile) {
                    $attachments[$question->id] = $file;
                }
            } elseif (is_string($value) && trim($value) !== '') {
                $answers[$question->id] = trim($value);
            }
        }

        $source = $this->string('source_id')->toString();

        return new ApplicantData(
            $this->string('name')->toString(),
            $this->string('email')->toString(),
            $this->filled('mobile') ? $this->string('mobile')->toString() : null,
            $source === '' ? null : $source,
            $answers,
            $attachments,
            $this->boolean('talent_pool'),
            $this->boolean('opposes_ai'),
            $this->boolean('consent_whatsapp'),
            $this->cv(),
        );
    }

    private function cv(): UploadedFile
    {
        $cv = $this->file('cv');

        abort_unless($cv instanceof UploadedFile, 422);

        return $cv;
    }

    /** @return Collection<int, VacancyQuestion> */
    private function questions(): Collection
    {
        return $this->questions ??= VacancyQuestion::query()->where('vacancy_id', GuardApplication::vacancy($this)->id)->orderBy('position')->get();
    }

    /** @param  Closure(string): mixed  $fail */
    private function isGoodTicket(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! resolve(ApplicationTicket::class)->isValid($value, GuardApplication::vacancy($this)->id)) {
            $fail(self::STALE_PAGE);
        }
    }

    /** @param  Closure(string): mixed  $fail */
    private function isPublicSource(string $attribute, mixed $value, Closure $fail): void
    {
        if (! PublicVacancies::sources()->whereKey($value)->exists()) {
            $fail(self::PICK_ONE);
        }
    }
}
