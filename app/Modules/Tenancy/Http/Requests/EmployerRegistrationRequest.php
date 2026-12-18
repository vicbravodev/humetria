<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The company's employer registration with the IMSS, as the IMSS card prints it (Y54-12345-10-1) or without its dashes and
 * spaces; empty takes it away. The owner and whoever manages the organization set it.
 */
final class EmployerRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-organization');
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['employer_registration' => ['nullable', 'string', EmployerRegistrationField::FORMAT]];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['employer_registration.regex' => EmployerRegistrationField::FORMAT_MESSAGE];
    }

    public function registration(): ?string
    {
        return $this->filled('employer_registration') ? $this->string('employer_registration')->toString() : null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['employer_registration' => EmployerRegistrationField::normalize($this->input('employer_registration'))]);
    }
}
