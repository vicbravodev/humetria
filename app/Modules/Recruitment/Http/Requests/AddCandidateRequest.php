<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Support\ManualApplicantData;
use App\Modules\Recruitment\Support\RecruitmentFiles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * A candidate RH adds by hand to a vacancy: name, email, celular, where they came from (or the employee they are) and
 * their CV if RH has it. Never their age, sex, marital status, photo or health.
 */
final class AddCandidateRequest extends FormRequest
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
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'source_id' => ['nullable', 'required_without:employee_id', 'uuid'],
            'employee_id' => ['nullable', 'uuid'],
            'cv' => ['nullable', 'file', 'max:'.intdiv(RecruitmentFiles::MAX_BYTES, 1024)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['source_id.required_without' => 'Elige de dónde llegó la persona.'];
    }

    public function applicant(): ManualApplicantData
    {
        $mobile = $this->string('mobile')->trim()->toString();
        $cv = $this->file('cv');

        return new ManualApplicantData(
            name: $this->string('name')->squish()->toString(),
            email: $this->string('email')->trim()->toString(),
            mobile: $mobile === '' ? null : $mobile,
            sourceId: $this->filled('source_id') ? $this->string('source_id')->toString() : null,
            employeeId: $this->filled('employee_id') ? $this->string('employee_id')->toString() : null,
            cv: $cv instanceof UploadedFile ? $cv : null,
        );
    }
}
