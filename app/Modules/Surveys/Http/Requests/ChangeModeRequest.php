<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use App\Modules\Surveys\Enums\SurveyMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The new mode of a survey the person manages. */
final class ChangeModeRequest extends FormRequest
{
    use ManagesSurvey;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['mode' => ['required', 'string', Rule::enum(SurveyMode::class)]];
    }

    public function mode(): SurveyMode
    {
        return SurveyMode::from($this->string('mode')->toString());
    }
}
