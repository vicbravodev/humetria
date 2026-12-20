<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Data\WorkCenterData;
use App\Modules\Tenancy\Enums\MexicanState;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\Tenancy\Support\MexicanTimezones;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The fields of a work center, to add one or to correct it. ResolveTenant has already checked that the person
 * belongs to the company; the global scope keeps the name check inside it.
 *
 * @phpstan-import-type FieldRules from TenantRules
 */
final class WorkCenterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-organization');
    }

    /**
     * @return array<string, FieldRules>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', TenantRules::SINGLE_LINE, $this->uniqueName(...)],
            'street' => ['required', 'string', 'max:150', TenantRules::SINGLE_LINE],
            'exterior_number' => ['required', 'string', 'max:20', TenantRules::SINGLE_LINE],
            'interior_number' => ['nullable', 'string', 'max:20', TenantRules::SINGLE_LINE],
            'neighborhood' => ['required', 'string', 'max:120', TenantRules::SINGLE_LINE],
            'postal_code' => ['required', 'string', 'regex:/\A[0-9]{5}\z/'],
            'municipality' => ['required', 'string', 'max:120', TenantRules::SINGLE_LINE],
            'state' => ['required', 'string', Rule::in(array_column(MexicanState::cases(), 'value'))],
            'main_activity' => ['required', 'string', 'max:200', TenantRules::SINGLE_LINE],
            // Empty: the zone the state and the municipality suggest (MexicanTimezones).
            'timezone' => ['nullable', 'string', Rule::in(MexicanTimezones::all())],
            // Without a source, or «company»: the center uses the company's registration (Datos legales).
            'employer_registration_source' => ['nullable', 'string', Rule::in(['company', 'own'])],
            'employer_registration' => ['nullable', 'required_if:employer_registration_source,own', 'string', EmployerRegistrationField::FORMAT],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'employer_registration.required_if' => 'Escribe el registro patronal de este centro.',
            'employer_registration.regex' => EmployerRegistrationField::FORMAT_MESSAGE,
        ];
    }

    public function toData(): WorkCenterData
    {
        $interiorNumber = $this->string('interior_number')->toString();

        return new WorkCenterData(
            name: $this->string('name')->toString(),
            street: $this->string('street')->toString(),
            exteriorNumber: $this->string('exterior_number')->toString(),
            interiorNumber: $interiorNumber === '' ? null : $interiorNumber,
            neighborhood: $this->string('neighborhood')->toString(),
            postalCode: $this->string('postal_code')->toString(),
            municipality: $this->string('municipality')->toString(),
            state: MexicanState::from($this->string('state')->toString()),
            mainActivity: $this->string('main_activity')->toString(),
            timezone: $this->filled('timezone') ? $this->string('timezone')->toString() : null,
            employerRegistration: $this->input('employer_registration_source') === 'own' ? $this->string('employer_registration')->toString() : null,
        );
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['employer_registration' => EmployerRegistrationField::normalize($this->input('employer_registration'))]);
    }

    /**
     * The name is unique inside the company whatever the case, archived work centers included, as the database's
     * index says; the one being corrected keeps its own.
     *
     * @param  Closure(string, string|null=): mixed  $fail
     */
    private function uniqueName(string $attribute, mixed $value, Closure $fail): void
    {
        $editing = $this->route('workCenter');

        $taken = is_string($value) && WorkCenter::query()
            ->whereRaw('lower(name) = lower(?)', [$value])
            ->when(is_string($editing), fn ($query) => $query->whereKeyNot($editing))
            ->exists();

        if ($taken) {
            $fail('Ya hay un centro de trabajo con este nombre.');
        }
    }
}
