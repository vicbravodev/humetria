<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** «Abrir expediente a mano»: the person whose file RH opens; whoever reviews the documents opens one. */
final class OpenFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('review-onboarding-documents') === true;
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
