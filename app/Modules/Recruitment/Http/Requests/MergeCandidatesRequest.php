<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** «Unir las dos candidaturas»: the employee's candidate the other one goes into. It moves consents and ARCO requests. */
final class MergeCandidatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-candidate-privacy') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['into' => ['required', 'uuid']];
    }

    public function into(): string
    {
        return $this->string('into')->toString();
    }
}
