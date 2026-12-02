<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The centers a person may also mark in (criterio 4.2): up to 3 ids, each once; none leaves only the base. Whoever manages
 * attendance sets them.
 */
final class PersonCentersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-attendance') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'centers' => ['sometimes', 'array', 'max:3', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_array($value) && count($value) !== count(array_unique($value, SORT_REGULAR))) {
                    $fail('Elige cada centro una sola vez.');
                }
            }],
            'centers.*' => ['required', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'centers.max' => 'Elige a lo más 3 centros además del suyo.',
        ];
    }

    /** @return list<string> */
    public function centers(): array
    {
        return array_values(array_filter($this->array('centers'), is_string(...)));
    }
}
