<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * What a person spent, to keep it and ask for it later («Por enviar», plan §6), from the app or from the portal: the amount
 * in pesos, the category (left empty with an invoice, the one it says), the day, an optional description and why it went
 * past the policy, and its receipt or none yet: the XML of its invoice as `invoice` (with its PDF as `receipt`), or a photo
 * or a PDF as `receipt`. The app sends the id it gave the expense, the same on every retry, and whether it waited on the
 * phone without signal (`from_queue`, «Por subir»); the portal's is given here when the page gives none. Whose it is comes from the session, never
 * from what is sent.
 */
final class DraftRequest extends FormRequest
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
            // The app gives every expense its id, the same on each retry; the portal may, or it is given here.
            'id' => [$this->routeIs('expenses.app.*') ? 'required' : 'nullable', 'uuid'],
            'amount' => ['required', PortalExpenseRequest::amountRule()],
            'category_id' => [$this->hasFile('invoice') ? 'nullable' : 'required', 'uuid'],
            'spent_on' => ['required', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:500'],
            'overrun_reason' => ['nullable', 'string', 'max:500'],
            'from_queue' => ['nullable', 'boolean'],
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
            'amount.required' => 'Escriba un monto mayor a cero, en pesos, como 1500.50.',
            'category_id.required' => 'Elija la categoría de este gasto.',
            'spent_on.required' => 'Escriba el día del gasto.',
            'invoice.file' => (new UnreadableCfdi('not_cfdi'))->getMessage(),
            'invoice.max' => (new UnreadableCfdi('too_large'))->getMessage(),
            'receipt.file' => 'El comprobante debe ser una foto JPG o PNG, o un PDF.',
            'receipt.max' => PortalExpenseRequest::tooLarge(),
        ];
    }

    /** The id of the expense: the one it was given, or a new one. */
    public function draftId(): string
    {
        return $this->filled('id') ? $this->string('id')->toString() : (string) Str::uuid();
    }

    public function line(): LineDraft
    {
        return PortalExpenseRequest::lineOf($this->only(['category_id', 'amount', 'spent_on', 'description', 'overrun_reason']), PortalExpenseRequest::filesOf($this, 'receipt', 'invoice'));
    }

    /** Whether it waited on the phone without signal, as «Por subir» (plan §6b). */
    public function fromQueue(): bool
    {
        return $this->boolean('from_queue');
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
