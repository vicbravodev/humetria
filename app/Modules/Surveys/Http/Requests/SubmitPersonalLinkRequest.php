<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * What a person of the roster sends by their personal link: only their answers by question key. Who they are is their
 * invitation's to say, never something they send. Whether the answers hold is AnswerSheet's to say; here only the shape.
 */
final class SubmitPersonalLinkRequest extends FormRequest
{
    protected function getRedirectUrl(): string
    {
        return self::page($this->route('token'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['answers' => ['present', 'array', 'max:300']];
    }

    /** @return array<array-key, mixed> */
    public function answers(): array
    {
        return $this->array('answers');
    }

    /** Back to the survey's own page: it sends no referrer (NoStoreResponse), so there is no «back» to go to. */
    public static function page(mixed $token): string
    {
        return route('surveys.respond.show', is_string($token) ? $token : '');
    }
}
