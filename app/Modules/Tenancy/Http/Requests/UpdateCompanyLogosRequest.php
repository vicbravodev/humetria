<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Models\Tenant;
use Closure;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The «Logo» card of «Configuración › Marca»: the logo for light, the one for dark, or both. The rules of the superadmin's
 * (UpdateTenantBrandRequest); only the owner saves it.
 */
final class UpdateCompanyLogosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-members');
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        // No SVG: mail clients do not show it, and it can carry a script.
        $image = ['file', 'mimes:png,jpg,jpeg,webp', 'max:2048', Rule::dimensions()->minHeight(40)->maxWidth(4000)->maxHeight(4000)];

        return [
            'logo' => ['required_without:logo_dark', 'nullable', ...$image],
            'logo_dark' => ['nullable', ...$image],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['logo.required_without' => 'Elige un archivo.'];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(#[RouteParameter('tenant')] Tenant $tenant): array
    {
        // The version for dark mode shows only beside a logo for light: it is refused while the company would have none.
        return [function (Validator $validator) use ($tenant): void {
            if ($this->hasFile('logo_dark') && ! $this->hasFile('logo') && $tenant->logo_path === null) {
                $validator->errors()->add('logo_dark', 'Sube primero el logo para modo claro.');
            }
        }];
    }

    public function logoPath(): ?string
    {
        return $this->pathOf('logo');
    }

    public function darkLogoPath(): ?string
    {
        return $this->pathOf('logo_dark');
    }

    private function pathOf(string $field): ?string
    {
        $file = $this->file($field);

        return $file instanceof UploadedFile ? ($file->getRealPath() ?: null) : null;
    }
}
