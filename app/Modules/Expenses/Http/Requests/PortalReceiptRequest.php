<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The new receipt a person gives from their portal for a line accounting rejected: the XML of its invoice as `invoice_0`
 * (with its PDF), or a photo or a PDF as `receipt_0`, as the first line of a reimbursement is sent (PortalExpenseRequest).
 */
final class PortalReceiptRequest extends FormRequest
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
        return [...PortalExpenseRequest::receiptRules(0), 'overrun_reason' => ['nullable', 'string', 'max:500']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return PortalExpenseRequest::receiptMessages();
    }

    /** Why the line goes past the policy with this receipt, as the person wrote it (AttachReceipt trims it). */
    public function overrunReason(): ?string
    {
        $reason = $this->input('overrun_reason');

        return is_string($reason) ? $reason : null;
    }

    /**
     * @return array{pdf: string|null, photo: string|null, xml: string|null}
     */
    public function receipt(): array
    {
        return PortalExpenseRequest::receiptOf($this, 0);
    }
}
