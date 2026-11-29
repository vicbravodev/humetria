<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Support\HiringScope;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use Illuminate\Foundation\Http\FormRequest;

/**
 * «Pedir una plaza» from the portal, in usted: the job, how many, new or a replacement, and what for. Where it is (center and
 * area) is where the boss works; the range is RH's to give. The session of the person is the credential.
 * The same form sends again one RH sent back with what to change.
 */
final class PortalRequisitionRequest extends FormRequest
{
    /** Sending one again: only one of the person's own, else a 404 before anything sent is read. */
    public function authorize(WorkerSession $session, HiringScope $scope): bool
    {
        $requisition = $this->route('requisition');

        if (is_string($requisition)) {
            $scope->requisition(($session->current() ?? abort(404))->employeeId, $requisition);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'job_title' => ['required', 'string', 'min:3', 'max:120'],
            'openings_count' => ['required', 'integer', 'between:1,50'],
            'reason' => ['required', 'in:new,replacement'],
            'justification' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'job_title.required' => 'Escriba el puesto.',
            'job_title.min' => 'Escriba el puesto.',
            'openings_count.required' => 'Diga cuántas plazas necesita.',
            'openings_count.between' => 'Pida de 1 a 50 plazas.',
            'openings_count.integer' => 'Pida de 1 a 50 plazas.',
            'reason.required' => 'Diga si es una plaza nueva o un reemplazo.',
            'reason.in' => 'Diga si es una plaza nueva o un reemplazo.',
            'justification.required' => 'Cuéntele a Recursos Humanos para qué la necesita.',
            'justification.min' => 'Cuéntele a Recursos Humanos para qué la necesita.',
        ];
    }

    public function jobTitle(): string
    {
        return $this->string('job_title')->trim()->toString();
    }

    public function openings(): int
    {
        return $this->integer('openings_count');
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }

    public function justification(): string
    {
        return $this->string('justification')->trim()->toString();
    }
}
