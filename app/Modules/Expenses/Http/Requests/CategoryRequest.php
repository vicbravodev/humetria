<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A category of expense: its name and the SAT prefixes that suggest it, typed separated by commas. Whoever manages Gastos
 * only. SaveCategory answers the rest: a name in use, an archived category.
 */
final class CategoryRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:80'],
            'sat_prefixes' => ['nullable', 'string', 'max:200', function (string $attribute, mixed $value, Closure $fail): void {
                foreach (is_string($value) ? self::split($value) : [] as $prefix) {
                    if (preg_match('/^\d{2,8}$/', $prefix) !== 1) {
                        $fail('Cada clave del SAT debe tener de 2 a 8 dígitos, separadas por comas.');

                        return;
                    }
                }
            }],
        ];
    }

    public function name(): string
    {
        return $this->string('name')->toString();
    }

    /**
     * @return list<string>
     */
    public function satPrefixes(): array
    {
        return self::split($this->string('sat_prefixes')->toString());
    }

    /**
     * @return list<string>
     */
    private static function split(string $typed): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', $typed)), fn (string $prefix): bool => $prefix !== ''));
    }
}
