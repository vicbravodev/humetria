<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Why a vacancy closes: it stays with the vacancy and in the audit trail. */
final class CloseVacancyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-vacancies') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:160']];
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }
}
