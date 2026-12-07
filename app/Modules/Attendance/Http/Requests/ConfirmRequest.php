<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A person confirms a week: the signature of their linked device and the digest of the week they read (WeekDigest). */
final class ConfirmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Without `credential` it begins the acta of the answer (the digest of the week read); with it, it
     * completes the one this browser began (its pending id and the key's signature).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->completes()
            ? ['pending' => ['required', 'uuid'], 'credential' => ['required', 'array']]
            : [
                'digest' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            ];
    }

    public function completes(): bool
    {
        return $this->has('credential');
    }

    public function pendingId(): string
    {
        return $this->string('pending')->toString();
    }

    /**
     * @return array<mixed>
     */
    public function credential(): array
    {
        return $this->array('credential');
    }

    public function digest(): string
    {
        return $this->string('digest')->toString();
    }
}
