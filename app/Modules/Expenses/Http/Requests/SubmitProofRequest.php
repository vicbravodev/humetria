<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The proof of an advance the person sends («Enviar comprobación», plan §8): why each line goes past the policy, by its id,
 * written now (P14). Whose advance it is comes from the session, never from what is sent.
 */
final class SubmitProofRequest extends FormRequest
{
    /** The session of the person is the credential (`worker.app`, or the portal's): the controller asks it who. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'overrun_reasons' => ['nullable', 'array'],
            'overrun_reasons.*' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['overrun_reasons.*.max' => 'Escriba por qué se pasó en a lo más 500 caracteres.'];
    }

    /**
     * Why each line goes past the policy, by its id; a reason sent blank is none.
     *
     * @return array<string, string>
     */
    public function overrunReasons(): array
    {
        $reasons = [];

        // Ids of lines are never numbers, so every key stays a string.
        foreach ($this->array('overrun_reasons') as $id => $reason) {
            if (is_string($id)) {
                $reasons[$id] = is_string($reason) ? $reason : '';
            }
        }

        return $reasons;
    }

    /** The app reads what is wrong by field (DraftRefusals); the portal's page, as any form. */
    protected function failedValidation(Validator $validator): void
    {
        if ($this->routeIs('expenses.app.*')) {
            throw DraftRefusals::invalid($validator);
        }

        parent::failedValidation($validator);
    }
}
