<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** RH approves or rejects a requisition: whoever may approve requisitions. Rejecting needs its reason, since the manager reads it. */
final class DecideRequisitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('approve-requisitions') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'required_if:decision,reject', 'string', 'min:5', 'max:500'],
        ];
    }

    public function approves(): bool
    {
        return $this->string('decision')->toString() === 'approve';
    }

    public function note(): ?string
    {
        return $this->approves() ? null : $this->string('note')->toString();
    }

    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}
