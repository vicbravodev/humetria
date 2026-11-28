<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Requests;

use App\Modules\Onboarding\Enums\MaritalStatus;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\PortalOnboarding;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * «Guardar mis datos» of «Mi ingreso»: the person's CURP, RFC and NSS, whether the gender of their CURP is right (asked
 * whenever a CURP is sent), the art. 25 fr. I data and their beneficiaries, whose shares add up to 100. Only someone with a
 * file in progress sends it; anyone else gets a 404 before anything sent is read.
 */
final class PortalDataRequest extends FormRequest
{
    private ?OnboardingFile $onboardingFile = null;

    public function authorize(WorkerSession $session): bool
    {
        $this->onboardingFile = PortalOnboarding::openFile(($session->current() ?? abort(404))->employeeId) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'curp' => ['nullable', 'string', 'max:18'],
            'rfc' => ['nullable', 'string', 'max:13'],
            'nss' => ['nullable', 'string', 'max:20'],
            'gender_confirmed' => ['nullable', 'required_with:curp', Rule::in(['yes', 'no'])],
            'marital_status' => ['nullable', Rule::enum(MaritalStatus::class)],
            'nationality' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:300'],
            'beneficiaries' => ['array', 'max:10'],
            'beneficiaries.*.name' => ['required', 'string', 'max:120'],
            'beneficiaries.*.relationship' => ['required', 'string', 'max:60'],
            'beneficiaries.*.percent' => ['required', 'integer', 'between:1,100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['gender_confirmed.required_with' => 'Díganos si el sexo de su CURP es correcto.'];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $beneficiaries = $this->beneficiaries();

            if (! $validator->errors()->has('beneficiaries*') && $beneficiaries !== [] && array_sum(array_column($beneficiaries, 'percent')) !== 100) {
                $validator->errors()->add('beneficiaries', 'Los porcentajes deben sumar 100 %.');
            }
        }];
    }

    public function onboardingFile(): OnboardingFile
    {
        return $this->onboardingFile ?? abort(404);
    }

    public function documents(): IdentityDocumentsData
    {
        return new IdentityDocumentsData($this->text('curp'), $this->text('rfc'), $this->text('nss'));
    }

    public function genderConfirmed(): ?bool
    {
        return $this->filled('gender_confirmed') ? $this->input('gender_confirmed') === 'yes' : null;
    }

    public function maritalStatus(): ?MaritalStatus
    {
        return $this->enum('marital_status', MaritalStatus::class);
    }

    public function text(string $key): ?string
    {
        $value = $this->string($key)->trim()->toString();

        return $value === '' ? null : $value;
    }

    /** @return list<array{name: string, relationship: string, percent: int}> */
    public function beneficiaries(): array
    {
        $rows = $this->input('beneficiaries');
        $beneficiaries = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $beneficiaries[] = [
                'name' => is_array($row) && is_string($row['name'] ?? null) ? trim($row['name']) : '',
                'relationship' => is_array($row) && is_string($row['relationship'] ?? null) ? trim($row['relationship']) : '',
                'percent' => is_array($row) && is_numeric($row['percent'] ?? null) ? (int) $row['percent'] : 0,
            ];
        }

        return $beneficiaries;
    }
}
