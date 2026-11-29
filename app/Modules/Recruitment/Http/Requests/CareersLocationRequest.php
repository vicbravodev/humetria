<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * A work center as the careers page shows it. SaveCareersLocation checks, through Tenancy, that the center is the company's
 * and in use. Whoever configures recruitment only.
 */
final class CareersLocationRequest extends FormRequest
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
        return [
            'work_center_id' => ['required', 'uuid'],
            'public_address' => ['required', 'string', 'max:300'],
            'how_to_get_there' => ['nullable', 'string', 'max:600'],
            'photo' => ['nullable', 'file'],
            'remove_photo' => ['nullable', 'boolean'],
        ];
    }

    public function workCenterId(): string
    {
        return $this->string('work_center_id')->toString();
    }

    public function publicAddress(): string
    {
        return $this->string('public_address')->toString();
    }

    public function howToGetThere(): ?string
    {
        return $this->filled('how_to_get_there') ? $this->string('how_to_get_there')->trim()->toString() : null;
    }

    public function photo(): ?UploadedFile
    {
        $file = $this->file('photo');

        return $file instanceof UploadedFile ? $file : null;
    }
}
