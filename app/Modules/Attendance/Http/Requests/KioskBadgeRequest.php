<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A person at the center's tablet (criterio 5.5): their badge, read with the camera or typed (any case, with or without dashes),
 * and their PIN of six numbers; the first time, the PIN twice. The screen's cookie authorizes the request.
 */
final class KioskBadgeRequest extends FormRequest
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
        return [
            'badge' => ['required', 'string', 'max:32'],
            'pin' => ['required', 'string', 'regex:/\A\d{6}\z/', ...($this->routeIs('attendance.device.kiosk.badge.first') ? ['confirmed'] : [])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'pin.regex' => 'El PIN son seis números.',
            'pin.confirmed' => 'Los dos PIN no son iguales.',
        ];
    }

    public function badge(): string
    {
        return $this->string('badge')->toString();
    }

    public function pin(): string
    {
        return $this->string('pin')->toString();
    }
}
