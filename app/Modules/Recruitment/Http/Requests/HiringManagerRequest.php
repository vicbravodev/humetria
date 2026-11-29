<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** «Marcar a un jefe»: the person RH marks as hiring manager; only whoever configures recruitment marks one. */
final class HiringManagerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-recruitment-settings') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['employee_id' => ['required', 'uuid']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['employee_id.required' => 'Elige a una persona.', 'employee_id.uuid' => 'Elige a una persona activa de la empresa.'];
    }

    public function employeeId(): string
    {
        return $this->string('employee_id')->toString();
    }

    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}
