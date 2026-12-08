<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Signatures\Data\Stroke;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The app signs the agreement (contract docs/api/marcar.md §3): first the version the person read and their stroke (none for
 * «No puedo trazar»), then the pending signature and the phone's signature of its hash. The person is the app's session, never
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
            // The person's stroke; none (or null) is «No puedo trazar»: the key alone signs.
            'stroke' => ['nullable', 'array', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== null && Stroke::fromInput($value) === null) {
                    $fail('No se pudo leer el trazo.');
                }
            }],
        ] : [
            'pending' => ['required', 'uuid'],
            'signature' => ['required', 'string', 'max:200'],
        ];
    }

    public function version(): int
    {
        return $this->integer('version');
    }

    public function stroke(): ?Stroke
    {
        return Stroke::fromInput($this->input('stroke'));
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
