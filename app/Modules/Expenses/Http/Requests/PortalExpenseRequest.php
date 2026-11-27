<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Data\RequestDraft;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use App\Modules\Expenses\Support\Pesos;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What a person asks for from their portal: an advance or a reimbursement, its reason, a project when it has one, the days
 * of the expense and its lines, each a category and an amount typed in pesos; in a reimbursement each line also brings the
 * day it was spent, an optional description and its receipt: the XML of its invoice as `invoice_{n}` with its PDF, or a
 * photo or a PDF without one, as `receipt_{n}`, beside the lines (flat names, as the portal's photos: an upload under a
 * nested name does not reach the browser tests' server). A line with an invoice may leave its category for the invoice to
 * say. Whose request it is comes from the session, never from what is sent.
 */
final class PortalExpenseRequest extends FormRequest
{
    /** The most lines a request takes: more is a sign of a list pasted in. */
    public const int MOST_LINES = 20;

    /** Why the request cannot be made, as "usted": the field it is said on and the words. */
    private const array REFUSALS = [
        'open_advance' => ['kind', 'Tiene un anticipo sin comprobar. Compruébelo antes de pedir otro.'],
        'category_unavailable' => ['lines', 'Uno de los conceptos ya no está disponible. Elija otro.'],
        'project_unavailable' => ['project_id', 'Ese proyecto ya no está disponible. Elija otro.'],
        'receipt_missing' => ['receipt_{n}', 'Cada gasto necesita su comprobante.'],
        'receipt_unreadable' => ['receipt_{n}', 'El comprobante debe ser una foto JPG o PNG, o un PDF.'],
        'invoice_other_company' => ['invoice_{n}', 'La factura no está a nombre de la empresa.'],
        'invoice_used' => ['invoice_{n}', 'Esta factura ya se usó.'],
        'invoice_short' => ['invoice_{n}', 'El monto de este gasto pasa del total de la factura.'],
        'spent_on_future' => ['lines.{n}.spent_on', 'El día del gasto no puede ser después de hoy.'],
        'category_missing' => ['lines.{n}.category_id', 'No encontramos la categoría en la factura. Elíjala.'],
    ];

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
        $perLine = [];
        $spent = $this->input('kind') === RequestKind::Reimbursement->value;

        foreach (array_keys($this->array('lines')) as $index) {
            $invoice = $spent && $this->hasFile("invoice_{$index}");
            $perLine["lines.{$index}.category_id"] = [$invoice ? 'nullable' : 'required', 'uuid'];

            if ($spent) {
                // The content decides what each is (CfdiReader, ReceiptFiles); here only that they came, and their weight.
                $perLine["invoice_{$index}"] = ['nullable', 'file', 'max:'.config()->integer('expenses.max_xml_kb')];
                $perLine["receipt_{$index}"] = ["required_without:invoice_{$index}", 'nullable', 'file', 'max:'.config()->integer('expenses.max_document_kb')];
            }
        }

        return [
            'kind' => ['required', Rule::enum(RequestKind::class)],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'project_id' => ['nullable', 'uuid'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'lines' => ['required', 'list', 'min:1', 'max:'.self::MOST_LINES],
            'lines.*' => ['array:category_id,amount,spent_on,description'],
            'lines.*.amount' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                $cents = is_string($value) ? Pesos::toCents($value) : null;

                if ($cents === null || $cents <= 0) {
                    $fail('Escriba un monto mayor a cero, en pesos, como 1500.50.');
                }
            }],
            'lines.*.spent_on' => ['exclude_unless:kind,reimbursement', 'required', 'date_format:Y-m-d'],
            'lines.*.description' => ['exclude_unless:kind,reimbursement', 'nullable', 'string', 'max:500'],
            ...$perLine,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.required' => 'Agregue al menos un concepto con su monto.',
            'lines.min' => 'Agregue al menos un concepto con su monto.',
            'lines.max' => 'Una solicitud lleva a lo más '.self::MOST_LINES.' conceptos.',
            'lines.*.category_id.required' => 'Elija la categoría de este concepto.',
            'lines.*.amount.required' => 'Escriba un monto mayor a cero, en pesos, como 1500.50.',
            'lines.*.spent_on.required' => 'Escriba el día del gasto.',
            'receipt_*.required_without' => 'Cada gasto necesita su comprobante.',
            'invoice_*.file' => (new UnreadableCfdi('not_cfdi'))->getMessage(),
            'invoice_*.max' => (new UnreadableCfdi('too_large'))->getMessage(),
            'receipt_*.file' => 'Cada gasto necesita su comprobante.',
            'receipt_*.max' => self::tooLarge(),
        ];
    }

    public function draft(string $employeeId): RequestDraft
    {
        $kind = $this->enum('kind', RequestKind::class) ?? RequestKind::Advance;
        $lines = [];

        foreach ($this->array('lines') as $index => $line) {
            $line = is_array($line) ? $line : [];
            $upload = $kind === RequestKind::Reimbursement ? $this->file("receipt_{$index}") : null;
            $receipt = $upload instanceof UploadedFile ? $upload->getRealPath() ?: null : null;
            $invoice = $kind === RequestKind::Reimbursement ? $this->file("invoice_{$index}") : null;
            // What the content of the file says it is, never its name: a PDF goes as one, anything else as a photo.
            $pdf = $upload instanceof UploadedFile && $upload->getMimeType() === 'application/pdf';
            $spentOn = $line['spent_on'] ?? null;
            $description = $line['description'] ?? null;

            $lines[] = new LineDraft(
                is_string($line['category_id'] ?? null) ? $line['category_id'] : '',
                is_string($line['amount'] ?? null) ? Pesos::toCents($line['amount']) ?? 0 : 0,
                is_string($spentOn) ? CarbonImmutable::parse($spentOn) : null,
                is_string($description) ? $description : null,
                $pdf ? $receipt : null,
                $pdf ? null : $receipt,
                $invoice instanceof UploadedFile ? $invoice->getRealPath() ?: null : null,
            );
        }

        $project = $this->string('project_id')->toString();

        return new RequestDraft(
            $employeeId,
            $kind,
            $this->string('reason')->toString(),
            $project === '' ? null : $project,
            CarbonImmutable::parse($this->string('starts_on')->toString()),
            CarbonImmutable::parse($this->string('ends_on')->toString()),
            $lines,
        );
    }

    /**
     * A refusal as the error of its field (the field of its line, for one of a line); an invoice that is not one says why
     * in the words of the reader; one with no words of its own goes to the reason.
     */
    public static function refusal(RequestRefused $refused): ValidationException
    {
        [$field, $message] = match ($refused->reason) {
            'receipt_too_large' => ['receipt_{n}', self::tooLarge()],
            'invoice_too_large' => ['invoice_{n}', (new UnreadableCfdi('too_large'))->getMessage()],
            'invoice_unreadable' => ['invoice_{n}', $refused->getPrevious()?->getMessage() ?? ''],
            default => self::REFUSALS[$refused->reason] ?? ['reason', 'No fue posible registrar su solicitud. Avise a Recursos Humanos.'],
        };

        if (str_contains($field, '{n}')) {
            $field = $refused->lineIndex === null ? 'lines' : str_replace('{n}', (string) $refused->lineIndex, $field);
        }

        return ValidationException::withMessages([$field => $message]);
    }

    private static function tooLarge(): string
    {
        return 'El comprobante debe pesar menos de '.(config()->integer('expenses.max_photo_kb') / 1024).' MB si es foto, o de '.(config()->integer('expenses.max_document_kb') / 1024).' MB si es PDF.';
    }
}
