<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Enums\PaidWith;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An expense the person keeps, moved to their advance whose money was given (`POST pending/{id}/move`, plan §6 and §8): the
 * advance, how it was paid (their own money when not said) and why it went past the policy, written now.
 */
final class MoveDraftRequest extends FormRequest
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
            'request_id' => ['required', 'uuid'],
            'paid_with' => ['nullable', Rule::enum(PaidWith::class)],
            'overrun_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'request_id.required' => 'Elija el anticipo.',
            'request_id.uuid' => 'Elija el anticipo.',
            'paid_with' => 'Elija con qué lo pagó: su dinero, la tarjeta o el monedero de la empresa.',
        ];
    }

    public function advanceId(): string
    {
        return $this->string('request_id')->toString();
    }

    public function paidWith(): ?PaidWith
    {
        return $this->enum('paid_with', PaidWith::class);
    }

    public function overrunReason(): ?string
    {
        return $this->filled('overrun_reason') ? $this->string('overrun_reason')->toString() : null;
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
