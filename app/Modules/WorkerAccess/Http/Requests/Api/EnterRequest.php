<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/** The signature of the phone is the credential: anyone may send one. */
final class EnterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'deviceKeyId' => ['required', 'string', 'uuid'],
            'challenge' => ['required', 'string', 'max:100'],
            'signature' => ['required', 'string', 'max:120'],
        ];
    }
}
