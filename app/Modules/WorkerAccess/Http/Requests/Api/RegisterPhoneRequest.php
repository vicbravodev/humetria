<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Requests\Api;

use App\Modules\WorkerAccess\Enums\PhonePlatform;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The invitation's token and the new key's signature are the credentials: anyone may send them. */
final class RegisterPhoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:200'],
            'challenge' => ['required', 'string', 'max:100'],
            'deviceKeyId' => ['required', 'string', 'uuid:4'],
            'publicKey' => ['required', 'string', 'max:1000'],
            'signature' => ['required', 'string', 'max:120'],
            'device.platform' => ['required', Rule::enum(PhonePlatform::class)],
            // Only plain characters: the name goes into the notice the person gets by email.
            'device.label' => ['required', 'string', 'max:60', 'regex:/^[\pL\pM\pN .\-_()]+$/u'],
        ];
    }
}
