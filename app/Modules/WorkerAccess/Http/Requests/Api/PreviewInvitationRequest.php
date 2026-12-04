<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/** The token in the body is the credential: anyone may send one. */
final class PreviewInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['token' => ['required', 'string', 'max:200']];
    }
}
