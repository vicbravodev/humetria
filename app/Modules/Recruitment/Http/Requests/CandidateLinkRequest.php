<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A candidate asks for a new personal link to their email. Anyone may ask: the answer is the same whether it is anyone's. */
final class CandidateLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email', 'max:254']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['email.required' => 'Escriba su correo.', 'email.email' => 'Escriba un correo válido.'];
    }

    public function email(): string
    {
        return mb_strtolower($this->string('email')->trim()->toString());
    }
}
