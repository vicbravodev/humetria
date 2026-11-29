<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * What someone with the open link sends: their answers by question key and, for an identified survey, their name. Whether
 * the answers hold is AnswerSheet's to say, and the name's rule is Respondent's; here only the shape and a ceiling.
 */
final class SubmitOpenLinkRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'answers' => ['present', 'array', 'max:300'],
            'respondent_name' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<array-key, mixed> */
    public function answers(): array
    {
        return $this->array('answers');
    }

    public function respondentName(): string
    {
        return $this->string('respondent_name')->toString();
    }
}
