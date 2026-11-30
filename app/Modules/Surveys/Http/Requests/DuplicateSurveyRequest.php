<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use App\Modules\Surveys\Enums\SurveyMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The name and mode of the copy of a survey the person manages. */
final class DuplicateSurveyRequest extends FormRequest
{
    use ManagesSurvey;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'mode' => ['required', 'string', Rule::enum(SurveyMode::class)],
        ];
    }

    public function name(): string
    {
        return $this->string('name')->trim()->toString();
    }

    public function mode(): SurveyMode
    {
        return SurveyMode::from($this->string('mode')->toString());
    }
}
