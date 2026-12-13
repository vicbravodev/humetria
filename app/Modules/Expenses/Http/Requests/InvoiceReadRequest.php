<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** The XML of an invoice, to read it before keeping an expense with it (`POST invoices/read`, plan §6). */
final class InvoiceReadRequest extends FormRequest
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
        return ['invoice' => ['required', 'file', 'max:'.config()->integer('expenses.max_xml_kb')]];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'invoice.required' => 'Agregue el XML de la factura.',
            'invoice.file' => (new UnreadableCfdi('not_cfdi'))->getMessage(),
            'invoice.max' => (new UnreadableCfdi('too_large'))->getMessage(),
        ];
    }

    /** The path of the invoice as it came. */
    public function invoice(): string
    {
        $invoice = $this->file('invoice');

        return $invoice instanceof UploadedFile ? (string) $invoice->getRealPath() : '';
    }

    protected function failedValidation(Validator $validator): void
    {
        throw DraftRefusals::invalid($validator);
    }
}
