<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Models\Requisition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * RH approves or rejects a requisition: whoever may approve requisitions. Rejecting needs its reason, since the manager
 * reads it; approving one the manager sent without its whole range needs the range RH gives it, which then stays fixed.
 */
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
        $rules = [
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'required_if:decision,reject', 'string', 'min:5', 'max:500'],
        ];

        if (! $this->needsRange()) {
            return $rules;
        }

        return [
            ...$rules,
            'salary_min' => ['required_if:decision,approve', 'nullable', 'numeric', 'min:1', 'max:10000000'],
            'salary_max' => ['required_if:decision,approve', 'nullable', 'numeric', 'gte:salary_min', 'max:10000000'],
            'salary_unit' => ['required_if:decision,approve', 'nullable', Rule::in(['MONTH', 'DAY', 'HOUR'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'salary_min.required_if' => 'Captura el rango: la requisición llegó sin él y la vacante no se publica sin rango.',
            'salary_max.required_if' => 'Captura el salario «hasta».',
            'salary_unit.required_if' => 'Elige si el rango es al mes, al día o por hora.',
            'salary_max.gte' => 'El salario «hasta» no puede ser menor que «desde».',
        ];
    }

    /**
     * The range RH gives a requisition that came without its whole range; null when it came with one.
     *
     * @return array{min: int, max: int, unit: string}|null
     */
    public function range(): ?array
    {
        return $this->approves() && $this->needsRange()
            ? ['min' => (int) round($this->float('salary_min') * 100), 'max' => (int) round($this->float('salary_max') * 100), 'unit' => $this->string('salary_unit')->toString()]
            : null;
    }

    /** Whether the requisition being answered lacks part of its range (one of another company is the controller's 404). */
    private function needsRange(): bool
    {
        $id = $this->route('requisition');
        $requisition = is_string($id) ? Requisition::query()->find($id) : null;

        return $requisition !== null && ! $requisition->hasRange();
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
