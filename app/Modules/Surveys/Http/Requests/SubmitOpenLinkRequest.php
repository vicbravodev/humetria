<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * What someone with the open link, or at a tablet in modo tableta, sends: their answers by question key and, for an identified
 * survey, their name. Whether the answers hold is AnswerSheet's to say, and the name's rule is Respondent's; here only the
 * shape and a ceiling.
 */
final class SubmitOpenLinkRequest extends FormRequest
{
    /** The survey's own page, at the same address it is sent to: it sends no referrer, so there is no «back» to go to. */
    protected function getRedirectUrl(): string
    {
        return $this->url();
    }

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

    /** Back to the survey's own page: it sends no referrer (NoStoreResponse), so there is no «back» to go to. */
    public static function page(mixed $token): string
    {
        return route('surveys.open.show', is_string($token) ? $token : '');
    }

    public function respondentName(): string
    {
        return $this->string('respondent_name')->toString();
    }
}
