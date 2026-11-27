<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Gastos on or off for one work center. Whoever manages Gastos only. */
final class CenterRequest extends FormRequest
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
        return ['enabled' => ['required', 'boolean']];
    }

    public function enabled(): bool
    {
        return $this->boolean('enabled');
    }
}
