<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Data\RequestDraft;
use App\Modules\Expenses\Enums\PaidWith;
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
        'open_advance' => ['kind', 'Tiene un anticipo abierto: en aprobación, sin comprobar o por devolver. Resuélvalo antes de pedir otro.'],
        'category_unavailable' => ['lines', 'Uno de los conceptos ya no está disponible. Elija otro.'],
        'project_unavailable' => ['project_id', 'Ese proyecto ya no está disponible. Elija otro.'],
        'receipt_missing' => ['receipt_{n}', 'Cada gasto necesita su comprobante.'],
        'receipt_unreadable' => ['receipt_{n}', 'El comprobante debe ser una foto JPG o PNG, o un PDF.'],
        'receipt_used' => ['receipt_{n}', 'Este comprobante ya se presentó en otro gasto.'],
        'invoice_other_company' => ['invoice_{n}', 'La factura no está a nombre de la empresa.'],
        'invoice_used' => ['invoice_{n}', 'Esta factura ya se usó.'],
        'invoice_pending' => ['invoice_{n}', 'Esta factura ya está en sus gastos por enviar.'],
        'invoice_held' => ['invoice_{n}', 'Esta factura ya está en los gastos por enviar de otra persona.'],
        'invoice_short' => ['invoice_{n}', 'El monto de este gasto pasa del total de la factura.'],
        'spent_on_future' => ['lines.{n}.spent_on', 'El día del gasto no puede ser después de hoy.'],
        'category_missing' => ['lines.{n}.category_id', 'No encontramos la categoría en la factura. Elíjala.'],
        'line_closed' => ['request', 'Esta solicitud ya no admite cambios.'],
        'line_estimate' => ['request', 'Esta solicitud ya no admite cambios.'],
        'too_many_lines' => ['lines', 'Una comprobación lleva a lo más 20 gastos.'],
        'no_lines' => ['lines', 'Agregue al menos un gasto con su comprobante.'],
        'lines_added' => ['request', 'Ya agregó gastos. Quítelos o envíe la comprobación.'],
        'last_line' => ['request', 'Es el único gasto. Si ya no aplica, cancele la solicitud.'],
        'not_cancellable' => ['request', 'Esta solicitud ya no se puede cancelar.'],
        'amount_not_positive' => ['lines.{n}.amount', 'Escriba un monto mayor a cero, en pesos, como 1500.50.'],
        'spent_on_missing' => ['lines.{n}.spent_on', 'Escriba el día del gasto.'],
        'overrun_reason_missing' => ['lines.{n}.overrun_reason', 'Este gasto pasa de lo que permite su política. Cuéntenos por qué se pasó.'],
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
        return self::rulesFor($this, self::MOST_LINES);
    }

    /**
     * The rules of a request sent as the portal sends it, with at most `$mostLines` lines: the app's API takes the same
     * fields for an advance (AppAdvanceRequest).
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(FormRequest $request, int $mostLines): array
    {
        $perLine = [];
        $spent = $request->input('kind') === RequestKind::Reimbursement->value;

        foreach (array_keys($request->array('lines')) as $index) {
            $invoice = $spent && $request->hasFile("invoice_{$index}");
            $perLine["lines.{$index}.category_id"] = [$invoice ? 'nullable' : 'required', 'uuid'];

            if ($spent) {
                $perLine = [...$perLine, ...self::receiptRules($index)];
            }
        }

        return [
            'kind' => ['required', Rule::enum(RequestKind::class)],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'project_id' => ['nullable', 'uuid'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'lines' => ['required', 'list', 'min:1', 'max:'.$mostLines],
            'lines.*' => ['array:category_id,amount,spent_on,description,overrun_reason'],
            'lines.*.overrun_reason' => ['nullable', 'string', 'max:500'],
            'lines.*.amount' => ['required', self::amountRule()],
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
        return self::messagesFor(self::MOST_LINES);
    }

    /**
     * The words of what is wrong, as "usted", for a request of at most `$mostLines` lines.
     *
     * @return array<string, string>
     */
    public static function messagesFor(int $mostLines): array
    {
        return [
            'lines.required' => 'Agregue al menos un concepto con su monto.',
            'lines.min' => 'Agregue al menos un concepto con su monto.',
            'lines.max' => 'Una solicitud lleva a lo más '.$mostLines.' conceptos.',
            'lines.*.category_id.required' => 'Elija la categoría de este concepto.',
            'lines.*.amount.required' => 'Escriba un monto mayor a cero, en pesos, como 1500.50.',
            'lines.*.spent_on.required' => 'Escriba el día del gasto.',
            ...self::receiptMessages(),
        ];
    }

    /**
     * The receipt of the line `$index` of what was spent: the XML of its invoice, or a photo or a PDF without one. The
     * content decides what each is (CfdiReader, ReceiptFiles); here only that they came, and their weight.
     *
     * @return array<string, list<string>>
     */
    public static function receiptRules(int $index): array
    {
        $rules = self::optionalReceiptRules($index);

        return [...$rules, "receipt_{$index}" => ["required_without:invoice_{$index}", ...$rules["receipt_{$index}"]]];
    }

    /**
     * The receipt of the line `$index` when it may come later (decisión 1): the same files and weights, none required.
     *
     * @return array<string, list<string>>
     */
    public static function optionalReceiptRules(int $index): array
    {
        return [
            "invoice_{$index}" => ['nullable', 'file', 'max:'.config()->integer('expenses.max_xml_kb')],
            "receipt_{$index}" => ['nullable', 'file', 'max:'.config()->integer('expenses.max_document_kb')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function receiptMessages(): array
    {
        return [
            'receipt_*.required_without' => 'Cada gasto necesita su comprobante.',
            'invoice_*.file' => (new UnreadableCfdi('not_cfdi'))->getMessage(),
            'invoice_*.max' => (new UnreadableCfdi('too_large'))->getMessage(),
            'receipt_*.file' => 'Cada gasto necesita su comprobante.',
            'receipt_*.max' => self::tooLarge(),
        ];
    }

    /**
     * An amount typed in pesos, above zero.
     *
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    public static function amountRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $cents = is_string($value) ? Pesos::toCents($value) : null;

            if ($cents === null || $cents <= 0) {
                $fail('Escriba un monto mayor a cero, en pesos, como 1500.50.');
            }
        };
    }

    /**
     * The paths of the uploads of the receipt of the line `$index`: its PDF, its photo and the XML of its invoice.
     *
     * @return array{pdf: string|null, photo: string|null, xml: string|null}
     */
    public static function receiptOf(FormRequest $request, int $index): array
    {
        return self::filesOf($request, "receipt_{$index}", "invoice_{$index}");
    }

    /**
     * The paths of the uploads of a receipt sent as `$receipt` (a photo or a PDF) and `$invoice` (the XML of its invoice).
     * What the content of the file says it is decides, never its name: a PDF goes as one, anything else as a photo.
     *
     * @return array{pdf: string|null, photo: string|null, xml: string|null}
     */
    public static function filesOf(FormRequest $request, string $receipt, string $invoice): array
    {
        $upload = $request->file($receipt);
        $path = $upload instanceof UploadedFile ? $upload->getRealPath() ?: null : null;
        $xml = $request->file($invoice);
        $pdf = $upload instanceof UploadedFile && $upload->getMimeType() === 'application/pdf';

        return [
            'pdf' => $pdf ? $path : null,
            'photo' => $pdf ? null : $path,
            'xml' => $xml instanceof UploadedFile ? $xml->getRealPath() ?: null : null,
        ];
    }

    public function draft(string $employeeId): RequestDraft
    {
        return self::draftOf($this, $employeeId);
    }

    /** What a request sent with the portal's fields asks for, once its rules passed; whose it is comes from the caller. */
    public static function draftOf(FormRequest $request, string $employeeId): RequestDraft
    {
        $kind = $request->enum('kind', RequestKind::class) ?? RequestKind::Advance;
        $lines = [];

        // A list (the rules say so): each receipt is of the line of its number.
        foreach (array_values($request->array('lines')) as $index => $line) {
            $lines[] = self::lineOf(is_array($line) ? $line : [], $kind === RequestKind::Reimbursement ? self::receiptOf($request, $index) : ['pdf' => null, 'photo' => null, 'xml' => null]);
        }

        $project = $request->string('project_id')->toString();

        return new RequestDraft(
            $employeeId,
            $kind,
            $request->string('reason')->toString(),
            $project === '' ? null : $project,
            CarbonImmutable::parse($request->string('starts_on')->toString()),
            CarbonImmutable::parse($request->string('ends_on')->toString()),
            $lines,
        );
    }

    /**
     * A line as it was sent, with the paths of its receipt.
     *
     * @param  array<mixed>  $line
     * @param  array{pdf: string|null, photo: string|null, xml: string|null}  $receipt
     */
    public static function lineOf(array $line, array $receipt): LineDraft
    {
        $spentOn = $line['spent_on'] ?? null;
        $description = $line['description'] ?? null;
        $overrun = $line['overrun_reason'] ?? null;

        return new LineDraft(
            is_string($line['category_id'] ?? null) ? $line['category_id'] : '',
            is_string($line['amount'] ?? null) ? Pesos::toCents($line['amount']) ?? 0 : 0,
            is_string($spentOn) ? CarbonImmutable::parse($spentOn) : null,
            is_string($description) ? $description : null,
            $receipt['pdf'],
            $receipt['photo'],
            $receipt['xml'],
            is_string($overrun) ? $overrun : null,
            // Only the proof of an advance says it (PortalProofLineRequest); a reimbursement is the person's money.
            PaidWith::tryFrom(is_string($line['paid_with'] ?? null) ? $line['paid_with'] : '') ?? PaidWith::Own,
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

    public static function tooLarge(): string
    {
        return 'El comprobante debe pesar menos de '.(config()->integer('expenses.max_photo_kb') / 1024).' MB si es foto, o de '.(config()->integer('expenses.max_document_kb') / 1024).' MB si es PDF.';
    }
}
