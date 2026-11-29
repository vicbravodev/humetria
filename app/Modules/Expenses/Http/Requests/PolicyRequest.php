<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Enums\PolicyScope;
use App\Modules\Expenses\Support\Pesos;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A policy of expenses: its name, whom it goes to and its caps, typed in pesos and read as cents; an empty cap is none.
 * Whoever manages Gastos only. SavePolicy answers the rest: a target already taken, a grade or a category not in use.
 */
final class PolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-expenses') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $amount = function (string $attribute, mixed $value, Closure $fail): void {
            $cents = is_string($value) ? Pesos::toCents($value) : null;

            if ($cents === null || $cents <= 0) {
                $fail('El :attribute debe ser un monto en pesos mayor que cero, como 1500 o 1500.50, sin comas.');
            }
        };

        return [
            'name' => ['required', 'string', 'max:80'],
            'scope' => ['required', Rule::enum(PolicyScope::class)],
            'staff_group' => ['nullable', 'required_if:scope,staff_group', 'string', Rule::in(['unionized', 'trusted'])],
            'job_grade_id' => ['nullable', 'required_if:scope,job_grade', 'uuid'],
            'no_invoice_cap' => ['nullable', 'string', $amount],
            'no_invoice_request_cap' => ['nullable', 'string', $amount],
            'caps' => ['nullable', 'array', function (string $attribute, mixed $value, Closure $fail): void {
                foreach (is_array($value) ? array_keys($value) : [] as $categoryId) {
                    if (! is_string($categoryId) || ! Str::isUuid($categoryId)) {
                        $fail('Una de las categorías no existe.');

                        return;
                    }
                }
            }],
            'caps.*' => ['nullable', 'string', $amount],
            'accept_up_to_cap' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'staff_group.required_if' => 'Elige sindicalizados o de confianza.',
            'staff_group.in' => 'Elige sindicalizados o de confianza.',
            'job_grade_id.required_if' => 'Elige el nivel de puesto.',
        ];
    }

    public function name(): string
    {
        return $this->string('name')->toString();
    }

    public function scope(): PolicyScope
    {
        return $this->enum('scope', PolicyScope::class) ?? PolicyScope::Default;
    }

    public function staffGroup(): ?string
    {
        return $this->filled('staff_group') ? $this->string('staff_group')->toString() : null;
    }

    public function jobGradeId(): ?string
    {
        return $this->filled('job_grade_id') ? $this->string('job_grade_id')->toString() : null;
    }

    /** Whether a receipt over its cap may be accepted for the cap: on when the form does not say. */
    public function acceptUpToCap(): bool
    {
        return $this->boolean('accept_up_to_cap', true);
    }

    public function noInvoiceCapCents(): ?int
    {
        return $this->filled('no_invoice_cap') ? Pesos::toCents($this->string('no_invoice_cap')->toString()) : null;
    }

    /** What a request may add up without invoice (C-17); none when left empty. */
    public function noInvoiceRequestCapCents(): ?int
    {
        return $this->filled('no_invoice_request_cap') ? Pesos::toCents($this->string('no_invoice_request_cap')->toString()) : null;
    }

    /**
     * The caps typed, by category id; the empty ones left out.
     *
     * @return array<string, int>
     */
    public function caps(): array
    {
        $caps = [];

        foreach ($this->array('caps') as $categoryId => $typed) {
            $cents = is_string($typed) ? Pesos::toCents($typed) : null;

            if ($cents !== null && is_string($categoryId)) {
                $caps[$categoryId] = $cents;
            }
        }

        return $caps;
    }
}
