<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The app signs the agreement (contract docs/api/marcar.md §3): first the version the person read, then the pending signature
 * and the phone's signature of its hash. No stroke: the app signs with the key alone. The person is the app's session, never
 * the body.
 */
final class AppAgreementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->routeIs('attendance.app.agreement.challenge') ? [
            'version' => ['required', 'integer', 'min:1'],
        ] : [
            'pending' => ['required', 'uuid'],
            'signature' => ['required', 'string', 'max:200'],
        ];
    }

    public function version(): int
    {
        return $this->integer('version');
    }

    public function pendingId(): string
    {
        return $this->string('pending')->toString();
    }

    public function signature(): string
    {
        return $this->string('signature')->toString();
    }
}
