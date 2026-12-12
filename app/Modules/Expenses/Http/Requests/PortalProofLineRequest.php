<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Enums\PaidWith;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One line of what was spent that a person adds to the proof of their advance from their portal, as the first line of a
 * reimbursement is sent (PortalExpenseRequest): a category (left empty with an invoice, the one it says), the amount in
 * pesos, the day, an optional description, how it was paid (the person's money or the advance unless said) and its receipt as `invoice_0` or `receipt_0`, which may come later. One at a time. Whose advance it
 * is comes from the session, never from what is sent.
 */
final class PortalProofLineRequest extends FormRequest
{
    /** The session of the person is the credential (RequireWorkerSession): the controller asks it who they are. */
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
            'lines' => ['required', 'list', 'size:1'],
            'lines.*' => ['array:category_id,amount,spent_on,description,overrun_reason,paid_with'],
            'lines.0.category_id' => [$this->hasFile('invoice_0') ? 'nullable' : 'required', 'uuid'],
            'lines.0.amount' => ['required', PortalExpenseRequest::amountRule()],
            'lines.0.spent_on' => ['required', 'date_format:Y-m-d'],
            'lines.0.description' => ['nullable', 'string', 'max:500'],
            'lines.0.overrun_reason' => ['nullable', 'string', 'max:500'],
            'lines.0.paid_with' => ['nullable', Rule::enum(PaidWith::class)],
            ...PortalExpenseRequest::optionalReceiptRules(0),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.required' => 'Agregue un gasto a la vez.',
            'lines.size' => 'Agregue un gasto a la vez.',
            'lines.0.category_id.required' => 'Elija la categoría de este concepto.',
            'lines.0.amount.required' => 'Escriba un monto mayor a cero, en pesos, como 1500.50.',
            'lines.0.spent_on.required' => 'Escriba el día del gasto.',
            'lines.0.paid_with' => 'Elija cómo lo pagó.',
            ...PortalExpenseRequest::receiptMessages(),
        ];
    }

    public function line(): LineDraft
    {
        $line = $this->array('lines')[0] ?? [];

        return PortalExpenseRequest::lineOf(is_array($line) ? $line : [], PortalExpenseRequest::receiptOf($this, 0));
    }
}
