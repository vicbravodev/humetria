<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** The signup requests RH chose on Por revisar to approve or reject at once: up to one page, each once. */
final class SignupRequestIdsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-organization');
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'request_ids' => ['required', 'array', 'min:1', 'max:25'],
            'request_ids.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    /** @return list<string> */
    public function ids(): array
    {
        return array_values(array_filter($this->array('request_ids'), is_string(...)));
    }
}
