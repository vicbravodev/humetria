<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The receipt an expense kept to ask for later waited for, or another instead of the one it had (`POST
 * pending/{id}/receipt`, plan §6): the XML of its invoice as `invoice` (with its PDF as `receipt`), or a photo or a PDF as
 * `receipt`; at least one.
 */
final class DraftReceiptRequest extends FormRequest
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
            'invoice' => ['nullable', 'file', 'max:'.config()->integer('expenses.max_xml_kb')],
            'receipt' => ['required_without:invoice', 'nullable', 'file', 'max:'.config()->integer('expenses.max_document_kb')],
            'overrun_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'receipt.required_without' => 'Agregue la foto o el PDF del comprobante, o el XML de la factura.',
            'invoice.file' => (new UnreadableCfdi('not_cfdi'))->getMessage(),
            'receipt.file' => 'El comprobante debe ser una foto JPG o PNG, o un PDF.',
        ];
    }

    /** Why a line rejected in review goes past the policy with this receipt, as the person wrote it (AttachReceipt trims it). */
    public function overrunReason(): ?string
    {
        $reason = $this->input('overrun_reason');

        return is_string($reason) ? $reason : null;
    }

    /**
     * The paths of its PDF, its photo and the XML of its invoice.
     *
     * @return array{pdf: string|null, photo: string|null, xml: string|null}
     */
    public function receipt(): array
    {
        return PortalExpenseRequest::filesOf($this, 'receipt', 'invoice');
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
