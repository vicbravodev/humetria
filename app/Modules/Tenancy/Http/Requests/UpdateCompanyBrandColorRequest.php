<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** The «Color de acento» card of «Configuración › Marca»: an accent of its own, or Humetría's. Only the owner saves it. */
final class UpdateCompanyBrandColorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-members');
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'use_brand_color' => ['boolean'],
            'brand_color' => ['required_if_accepted:use_brand_color', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
    }

    /** The color picked while «usar color propio» is on; none (Humetría's) otherwise. */
    public function color(): ?string
    {
        $color = $this->validated('brand_color');

        return $this->boolean('use_brand_color') && is_string($color) ? $color : null;
    }
}
