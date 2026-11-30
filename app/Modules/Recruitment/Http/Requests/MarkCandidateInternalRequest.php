<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** «Marcar como empleado interno»: the employee of the company the candidate is. */
final class MarkCandidateInternalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('review-candidates') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['employee_id' => ['required', 'uuid']];
    }

    public function employeeId(): string
    {
        return $this->string('employee_id')->toString();
    }
}
