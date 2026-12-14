<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Requests;

use App\Modules\Organization\Data\SignupApproval;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Support\ManagerRules;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * What RH completes to approve a signup request, checked as Empleados checks it: the area and the job title, the gender the
 * person said (RH may correct it), and, if RH wants, the manager, the employee number and the day they joined. Whether the
 * company already has that email is the approval's own check, under its lock.
 */
final class ApproveSignupRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-organization');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = EmployeeRequest::fieldRules();

        return [
            'area' => $rules['area'],
            'job_title' => $rules['job_title'],
            'gender' => $rules['gender'],
            'employee_number' => $rules['employee_number'],
            'hired_on' => $rules['hired_on'],
            'manager_id' => $rules['manager_id'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        // The public form asks for «Sexo»: RH reads the same word.
        return ['gender' => 'sexo'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['gender.required' => 'Elige su sexo: mujer, hombre u otro.'];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach (EmployeeRequest::taken(['employee_number' => $this->input('employee_number')], null) as $field => $message) {
                $validator->errors()->add($field, $message);
            }

            $manager = $this->input('manager_id');
            $violation = is_string($manager) ? resolve(ManagerRules::class)->violation(null, $manager) : null;

            if ($violation !== null) {
                $validator->errors()->add('manager_id', $violation);
            }
        }];
    }

    public function toData(): SignupApproval
    {
        return new SignupApproval(
            area: $this->string('area')->trim()->toString(),
            jobTitle: $this->string('job_title')->trim()->toString(),
            gender: Gender::from($this->string('gender')->toString()),
            managerId: $this->filled('manager_id') ? $this->string('manager_id')->toString() : null,
            employeeNumber: $this->filled('employee_number') ? $this->string('employee_number')->trim()->toString() : null,
            hiredOn: $this->date('hired_on', '!Y-m-d')?->toImmutable(),
        );
    }
}
