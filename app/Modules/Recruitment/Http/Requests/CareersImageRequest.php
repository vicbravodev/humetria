<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * The cover of the careers page, or a team photo with its caption. CareersImages decides by the content whether it is an
 * image and how heavy it may be. Whoever configures recruitment only.
 */
final class CareersImageRequest extends FormRequest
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
        return $this->routeIs('tenant.recruitment.settings.careers.cover.store')
            ? ['cover' => ['required', 'file']]
            : ['photo' => ['required', 'file'], 'caption' => ['required', 'string', 'max:120']];
    }

    public function upload(): UploadedFile
    {
        $file = $this->file($this->routeIs('tenant.recruitment.settings.careers.cover.store') ? 'cover' : 'photo');

        return $file instanceof UploadedFile ? $file : abort(422);
    }

    public function caption(): string
    {
        return $this->string('caption')->toString();
    }
}
