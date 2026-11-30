<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Enums\DataRequestType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A candidate exercises an ARCO right from their personal link (C-09): a copy, a correction, an erasure or an opposition.
 * What to correct or what they oppose they say in their words, up to 500 characters; a copy or an erasure takes none. Who
 * asks is their link's cookie, read by the controller: anyone may send the form, only a candidate files anything.
 */
final class CandidateDataRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['nullable', Rule::enum(DataRequestType::class)],
            'details' => [Rule::requiredIf($this->takesDetails()), 'nullable', 'string', 'max:500', 'regex:/\S/u'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'details.required' => $this->type() === DataRequestType::Rectification ? 'Escriba qué dato hay que corregir.' : 'Escriba a qué uso de sus datos se opone.',
            'details.max' => 'Escriba hasta 500 caracteres.',
            'type.enum' => 'Elija qué quiere pedir.',
        ];
    }

    /** A request without a kind is the copy of their data, as the page always asked for it. */
    public function type(): DataRequestType
    {
        return DataRequestType::tryFrom($this->string('type')->toString()) ?? DataRequestType::Access;
    }

    /** Their words, trimmed, only for the kinds that take them. */
    public function details(): ?string
    {
        return $this->takesDetails() ? trim($this->string('details')->toString()) : null;
    }

    private function takesDetails(): bool
    {
        return in_array($this->type(), [DataRequestType::Rectification, DataRequestType::Opposition], true);
    }
}
