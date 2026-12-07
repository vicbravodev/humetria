<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Signatures\Data\Stroke;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A person signs the agreement apart (criterio 5.1): to begin, the version they read and their stroke (or null, «No puedo
 * trazar»); to complete, the signature begun and their key's answer, which alone proves who signed. There is no account to
 * authorize: the controller asks the person Marcar remembers or whose portal is open.
 */
final class AcceptAgreementRequest extends FormRequest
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
        return $this->routeIs('attendance.device.agreement.options') ? [
            'version' => ['required', 'integer', 'min:1'],
            'stroke' => ['present', 'nullable', 'array', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== null && Stroke::fromInput($value) === null) {
                    $fail('No se pudo leer el trazo.');
                }
            }],
        ] : [
            'pending' => ['required', 'uuid'],
            'credential' => ['required', 'array'],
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

    /**
     * @return array<mixed>
     */
    public function credential(): array
    {
        return $this->array('credential');
    }
}
