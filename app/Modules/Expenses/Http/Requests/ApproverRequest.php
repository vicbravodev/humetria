<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Who approves the expenses of one person first; no approver takes the exception away. Whoever manages Gastos only.
 * SaveApproverOverride answers the rest: a person of another company, the person themself.
 */
final class ApproverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-expenses') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['employee_id' => ['required', 'uuid'], 'approver_id' => ['nullable', 'uuid']];
    }

    public function employeeId(): string
    {
        return $this->string('employee_id')->toString();
    }

    public function approverId(): ?string
    {
        return $this->filled('approver_id') ? $this->string('approver_id')->toString() : null;
    }
}
