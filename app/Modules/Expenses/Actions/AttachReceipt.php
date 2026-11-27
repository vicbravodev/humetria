<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use App\Modules\Expenses\Jobs\VerifyCfdi;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The receipt of what was spent (diseño §5.3). With an invoice, its CFDI (and its PDF when it comes) is read and must be to
 * the company (the RFC of the person's work center), never used by another line of the company, and at least the amount of
 * the line: then the line is deductible and, where the SAT is switched on, waits for it. Without one, a photo or a PDF is required and the line is not
 * deductible; above the no-invoice cap of the person's policy it is marked, never refused. The files arrive as the paths of
 * the uploads the request already received (Actions never touch HTTP), and nothing stays on the disk when the line is not
 * saved.
 */
final readonly class AttachReceipt
{
    public function __construct(
        private ReceiptFiles $files,
        private PolicyResolver $policies,
        private Roster $roster,
        private WorkCenters $workCenters,
    ) {}

    /**
     * @throws RequestRefused receipt_missing, receipt_unreadable, receipt_too_large, invoice_unreadable (the UnreadableCfdi
     *                        as its previous), invoice_other_company, invoice_used or invoice_short
     */
    public function handle(string $lineId, ?string $xml, ?string $pdf, ?string $photo): ExpenseLine
    {
        $line = ExpenseLine::query()->findOrFail($lineId);

        if ($xml === null && $pdf === null && $photo === null) {
            throw new RequestRefused('receipt_missing');
        }

        $employeeId = ExpenseRequest::query()->findOrFail($line->request_id)->employee_id;
        // Read once: what is stored is exactly what the reader checked.
        $xml = $xml === null ? null : (string) file_get_contents($xml);
        $invoice = $xml === null ? null : $this->checkedInvoice($line, $employeeId, $xml);
        $stored = [];
        // Where the SAT is switched off it is never asked: the invoice stays «no consultado» (null), never pending forever.
        $asksSat = config()->boolean('expenses.sat_enabled');

        try {
            // Stored inside the transaction: a rollback gives the quota back, and the files are deleted after it.
            $saved = DB::transaction(function () use ($line, $employeeId, $invoice, $asksSat, $xml, $pdf, $photo, &$stored): ExpenseLine {
                $xmlPath = $xml === null ? null : $stored[] = $this->files->keepXml($xml, $line->tenant_id);
                $pdfPath = $pdf === null ? null : $stored[] = $this->files->keepPdf($pdf, $line->tenant_id);
                $photoPath = $photo === null ? null : $stored[] = $this->files->keepPhoto($photo, $line->tenant_id);

                $line->forceFill([
                    'xml_path' => $xmlPath,
                    'pdf_path' => $pdfPath,
                    'photo_path' => $photoPath,
                    'deductible' => $invoice !== null,
                    'status' => LineStatus::Pending,
                    // An invoice keeps only the mark of the category's cap; the no-invoice cap is for what has none.
                    'exceeds_policy' => $line->exceeds_policy || ($invoice === null && $this->aboveNoInvoiceCap($line, $employeeId)),
                    ...($invoice === null ? [] : [
                        'cfdi_uuid' => $invoice->uuid,
                        'issuer_rfc' => $invoice->issuerRfc,
                        'receiver_rfc' => $invoice->receiverRfc,
                        'cfdi_total_cents' => $invoice->totalCents,
                        'sat_status' => $asksSat ? SatStatus::Pending : null,
                    ]),
                ])->save();

                Log::info('expenses.receipt_attached', ['line_id' => $line->id, 'request_id' => $line->request_id, 'files' => count($stored), 'deductible' => $line->deductible, 'exceeds_policy' => $line->exceeds_policy]);

                return $line;
            });
        } catch (UniqueConstraintViolationException $violation) {
            // Another line took the invoice between the check and the save: the transaction (a savepoint inside the
            // request's) is already rolled back, so the request's can still answer. Any other index is not this.
            $this->files->delete(...$stored);

            throw $violation->index === 'expense_lines_cfdi_once' ? new RequestRefused('invoice_used') : $violation;
        } catch (Throwable $failure) {
            $this->files->delete(...$stored);

            throw $failure;
        }

        // Nothing waits for the SAT: it is asked once the request is committed, and only where it is switched on.
        if ($invoice !== null && $asksSat) {
            VerifyCfdi::dispatch($saved->tenant_id, $saved->id);
        }

        return $saved;
    }

    /** What the invoice (its bytes) says, once it is to the company, unused and enough for the line; nothing is stored before. */
    private function checkedInvoice(ExpenseLine $line, string $employeeId, string $xml): CfdiFacts
    {
        try {
            $invoice = CfdiReader::read($xml);
        } catch (UnreadableCfdi $unreadable) {
            throw new RequestRefused('invoice_unreadable', previous: $unreadable);
        }

        $workCenterId = $this->roster->find($employeeId)?->workCenterId;
        $company = $workCenterId === null ? null : $this->workCenters->profile($workCenterId)?->rfc;

        // The company's RFC is kept as the SAT writes it (tenants_rfc_format), as the reader gives the receiver's.
        if ($company === null || $company !== $invoice->receiverRfc) {
            throw new RequestRefused('invoice_other_company');
        }

        if (ExpenseLine::query()->where('cfdi_uuid', $invoice->uuid)->exists()) {
            throw new RequestRefused('invoice_used');
        }

        if ($line->amount_cents > $invoice->totalCents) {
            throw new RequestRefused('invoice_short');
        }

        return $invoice;
    }

    private function aboveNoInvoiceCap(ExpenseLine $line, string $employeeId): bool
    {
        $cap = ($this->policies->for([$employeeId])[$employeeId] ?? new PolicyTerms)->noInvoiceCap();

        return $cap !== null && $line->amount_cents > $cap;
    }
}
