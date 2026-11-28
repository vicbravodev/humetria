<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** «Pedir un cambio al jefe»: what the manager should change, 5 to 500 characters; only whoever approves requisitions asks. */
final class RequisitionChangeRequest extends FormRequest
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
        return ['note' => ['required', 'string', 'min:5', 'max:500']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['note.required' => 'Escribe qué debe cambiar: quien la pidió lo verá.'];
    }

    public function note(): string
    {
        return $this->string('note')->toString();
    }

    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}
