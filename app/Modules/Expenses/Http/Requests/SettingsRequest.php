<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Support\Pesos;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The rules of Gastos for the whole company (diseño §5.5). Whoever manages Gastos only. The threshold is typed in pesos and
 * read as cents; empty means none.
 */
final class SettingsRequest extends FormRequest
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
        return [
            'approval_levels' => ['required', 'integer', 'between:1,5'],
            'threshold' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                $cents = is_string($value) ? Pesos::toCents($value) : null;

                if ($cents === null || $cents <= 0) {
                    $fail('El :attribute debe ser un monto en pesos mayor que cero, como 5,000 o 5,000.50.');
                }
            }],
            'escalation_business_days' => ['required', 'integer', 'between:1,30'],
            'proof_business_days' => ['required', 'integer', 'between:1,60'],
            'block_open_advances' => ['nullable', 'boolean'],
            'isr_cap_warnings' => ['nullable', 'boolean'],
        ];
    }

    public function approvalLevels(): int
    {
        return $this->integer('approval_levels');
    }

    public function thresholdCents(): ?int
    {
        return $this->filled('threshold') ? Pesos::toCents($this->string('threshold')->toString()) : null;
    }

    public function escalationBusinessDays(): int
    {
        return $this->integer('escalation_business_days');
    }

    public function proofBusinessDays(): int
    {
        return $this->integer('proof_business_days');
    }

    public function blockOpenAdvances(): bool
    {
        return $this->boolean('block_open_advances');
    }

    /** On unless it says off: the caps of the LISR are told to accounting by default (C-25). */
    public function isrCapWarnings(): bool
    {
        return $this->boolean('isr_cap_warnings', true);
    }
}
