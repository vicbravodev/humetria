<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The applications of a vacancy chosen on its board, and the reason of the catalog they are rejected with. */
final class RejectApplicationsRequest extends FormRequest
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
            'application_ids' => ['required', 'array', 'min:1', 'max:200'],
            'application_ids.*' => ['required', 'uuid', 'distinct'],
            'reason_id' => ['required', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['reason_id.required' => 'Elige el motivo del rechazo.'];
    }

    /** @return list<string> */
    public function applicationIds(): array
    {
        return array_values(array_filter($this->array('application_ids'), is_string(...)));
    }

    public function reasonId(): string
    {
        return $this->string('reason_id')->toString();
    }
}
