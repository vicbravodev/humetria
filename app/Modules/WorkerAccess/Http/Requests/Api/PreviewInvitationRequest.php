<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/** The token in the body, or the short code of the same invitation, is the credential: anyone may send one, never both. */
final class PreviewInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'token' => ['required_without:code', 'prohibits:code', 'string', 'max:200'],
            'code' => ['required_without:token', 'string', 'max:20'],
        ];
    }
}
