<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** What was typed in a field of a new application of a survey the person manages, to offer the values already used. */
final class SuggestFieldValuesRequest extends FormRequest
{
    use ManagesSurvey;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:120']];
    }

    public function typed(): string
    {
        return $this->string('q')->toString();
    }
}
