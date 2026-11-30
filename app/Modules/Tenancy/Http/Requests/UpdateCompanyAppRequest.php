<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The «Ícono de la app» card of «Configuración › Marca»: the square mark (if one was chosen), the background behind it and
 * the name under it. Only the owner saves it.
 */
final class UpdateCompanyAppRequest extends FormRequest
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
        // No SVG: GD does not read it, and it can carry a script. Square, and big enough for the 512 px icon to be sharp.
        return [
            'app_icon' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', Rule::dimensions()->minWidth(512)->minHeight(512)->maxWidth(4000)->maxHeight(4000)->ratio(1)],
            'icon_background' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'short_name' => ['nullable', 'string', 'max:12'],
        ];
    }

    public function iconPath(): ?string
    {
        $icon = $this->file('app_icon');

        return $icon instanceof UploadedFile ? ($icon->getRealPath() ?: null) : null;
    }

    public function background(): string
    {
        return $this->string('icon_background')->toString();
    }

    /** The name it gave; null (empty) cuts its trade name. */
    public function shortName(): ?string
    {
        $name = $this->string('short_name')->trim()->toString();

        return $name === '' ? null : $name;
    }
}
