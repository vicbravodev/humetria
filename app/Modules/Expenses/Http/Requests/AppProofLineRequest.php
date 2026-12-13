<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Enums\PaidWith;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What was spent that the person adds from the app to the proof of their advance (plan §8), as an expense is kept
 * (DraftRequest): the amount in pesos, the category (left empty with an invoice, the one it says), the day, an optional
 * description, why it went past the policy, how it was paid (C-27: their money or the advance unless said) and its receipt
 * or none yet. The app may send the id it gave it, the same on every retry (§6b). Whose advance it is comes from the
 * session, never from what is sent.
 */
final class AppProofLineRequest extends FormRequest
{
    /** The session of the person is the credential (`worker.app`): the controller asks it who. */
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
            'id' => ['nullable', 'uuid'],
            'amount' => ['required', PortalExpenseRequest::amountRule()],
            'category_id' => [$this->hasFile('invoice') ? 'nullable' : 'required', 'uuid'],
            'spent_on' => ['required', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:500'],
            'overrun_reason' => ['nullable', 'string', 'max:500'],
            'paid_with' => ['nullable', Rule::enum(PaidWith::class)],
            'invoice' => ['nullable', 'file', 'max:'.config()->integer('expenses.max_xml_kb')],
            'receipt' => ['nullable', 'file', 'max:'.config()->integer('expenses.max_document_kb')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...(new DraftRequest)->messages(),
            'paid_with' => 'Elija cómo lo pagó.',
        ];
    }

    /** The id the phone gave it, if any. */
    public function lineId(): ?string
    {
        return $this->filled('id') ? $this->string('id')->toString() : null;
    }

    public function line(): LineDraft
    {
        return PortalExpenseRequest::lineOf($this->only(['category_id', 'amount', 'spent_on', 'description', 'overrun_reason', 'paid_with']), PortalExpenseRequest::filesOf($this, 'receipt', 'invoice'));
    }

    /** The app reads what is wrong by field (DraftRefusals). */
    protected function failedValidation(Validator $validator): void
    {
        throw DraftRefusals::invalid($validator);
    }
}
