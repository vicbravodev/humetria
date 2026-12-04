<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Another name for a QR screen and, when sent, whether it takes marks with a badge and a PIN. */
final class KioskNameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-attendance') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:60'], 'may_punch' => ['sometimes', 'boolean']];
    }
}
