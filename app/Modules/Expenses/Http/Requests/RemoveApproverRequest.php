<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Takes the exception of one person away: their org chart says again who approves. Whoever manages Gastos only. */
final class RemoveApproverRequest extends FormRequest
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
        return ['employee_id' => ['required', 'uuid']];
    }

    public function employeeId(): string
    {
        return $this->string('employee_id')->toString();
    }
}
