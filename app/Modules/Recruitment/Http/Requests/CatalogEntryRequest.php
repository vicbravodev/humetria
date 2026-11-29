<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The name of a rejection reason or a source. SaveCatalogEntry refuses a repeated one. */
final class CatalogEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-recruitment-settings') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120']];
    }

    public function name(): string
    {
        return $this->string('name')->toString();
    }
}
