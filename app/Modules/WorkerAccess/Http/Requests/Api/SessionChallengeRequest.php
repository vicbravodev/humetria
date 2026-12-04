<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/** Anyone may ask for a challenge: it is useless without the private key of the phone. */
final class SessionChallengeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['deviceKeyId' => ['required', 'string', 'uuid']];
    }
}
