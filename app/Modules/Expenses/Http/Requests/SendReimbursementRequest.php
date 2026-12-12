<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Actions\AddProofLine;
use App\Modules\Expenses\Data\DraftsToSend;
use App\Modules\Expenses\Exceptions\RequestRefused;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The expenses the person keeps that they ask to be reimbursed for (`POST requests`, plan §6): from 1 to 20 by their ids, a
 * reason, maybe a project, and why each goes past the policy by its id, written now.
 */
final class SendReimbursementRequest extends FormRequest
{
    /** The session of the person is the credential (`worker.app`, or the portal's): the controller asks it who. */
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
            'pending_ids' => ['present', 'list', 'min:1', 'max:'.AddProofLine::MOST_LINES],
            'pending_ids.*' => ['uuid', 'distinct'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'project_id' => ['nullable', 'uuid'],
            'overrun_reasons' => ['nullable', 'array'],
            'overrun_reasons.*' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $gone = DraftRefusals::of(new RequestRefused('draft_gone'))[1];

        return [
            'pending_ids.min' => DraftRefusals::of(new RequestRefused('no_lines'))[1],
            'pending_ids.max' => DraftRefusals::of(new RequestRefused('too_many_lines'))[1],
            'pending_ids.*.uuid' => $gone,
            'pending_ids.*.distinct' => $gone,
            'reason.required' => 'Cuéntenos para qué fueron estos gastos.',
            'overrun_reasons.*.max' => 'Escriba por qué se pasó en a lo más 500 caracteres.',
        ];
    }

    public function sending(string $employeeId): DraftsToSend
    {
        $project = $this->string('project_id')->toString();
        $overruns = [];

        // Ids of expenses are never numbers, so every key stays a string; a reason sent blank is none.
        foreach ($this->array('overrun_reasons') as $id => $reason) {
            if (is_string($id)) {
                $overruns[$id] = is_string($reason) ? $reason : '';
            }
        }

        return new DraftsToSend(
            $employeeId,
            array_values(array_filter($this->array('pending_ids'), is_string(...))),
            $this->string('reason')->toString(),
            $project === '' ? null : $project,
            $overruns,
        );
    }

    /** The app reads what is wrong by field (DraftRefusals); the portal's page, as any form. */
    protected function failedValidation(Validator $validator): void
    {
        if ($this->routeIs('expenses.app.*')) {
            throw DraftRefusals::invalid($validator);
        }

        parent::failedValidation($validator);
    }
}
