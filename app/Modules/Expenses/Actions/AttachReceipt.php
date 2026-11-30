<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use App\Modules\Expenses\Jobs\VerifyCfdi;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Expenses\Support\RequestLock;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
 * saved. Only what was spent takes a receipt, never an estimate. From the portal (`replace()`) the person gives the receipt
 * of a line of their own advance still being proven, or of one accounting rejected; the old files go once the new are kept.
 */
final readonly class AttachReceipt
{
    public function __construct(
        private ReceiptFiles $files,
        private PolicyResolver $policies,
        private Roster $roster,
        private WorkCenters $workCenters,
        private ExpenseNotifier $notifier,
    ) {}

    /**
     * The receipt the person gives from their portal for a line of theirs: one of their released advance, or one accounting
     * rejected while it reviews. The line waits for accounting again, who is told so; the files of the receipt it had go,
     * with their room.
     *
     * @throws ModelNotFoundException<ExpenseLine|ExpenseRequest> when the line is not of a request of this person
     * @throws RequestRefused line_closed, or what `handle()` refuses
     */
    public function replace(string $lineId, string $employeeId, ?string $xml, ?string $pdf, ?string $photo): ExpenseLine
    {
        $requestId = ExpenseLine::query()->findOrFail($lineId, ['request_id'])->request_id;
        ExpenseRequest::query()->where('employee_id', $employeeId)->findOrFail($requestId, ['id']);
        $old = [];
        $review = null;

        $saved = DB::transaction(function () use ($lineId, $requestId, $xml, $pdf, $photo, &$old, &$review): ExpenseLine {
            // Held until the end: accounting never reviews a receipt while it is being replaced.
            RequestLock::of($requestId);
            $request = ExpenseRequest::query()->lockForUpdate()->findOrFail($requestId);
            $line = ExpenseLine::query()->findOrFail($lineId);
            $proving = $request->kind === RequestKind::Advance && $request->status === RequestStatus::Released;

            if (! $proving && ! ($request->status === RequestStatus::InReview && $line->status === LineStatus::Rejected)) {
                throw new RequestRefused('line_closed');
            }

            $old = array_values(array_filter([$line->xml_path, $line->pdf_path, $line->photo_path]));

            if (! $proving) {
                // Accounting has something to review again: its business days count from today, and the owner may be told.
                $request->update(['step_started_on' => CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString(), 'owner_alerted_at' => null]);
                $review = $request;
            }

            return $this->handle($lineId, $xml, $pdf, $photo);
        });

        // Kept for good: the old receipt goes, and its room is given back; accounting is told it has it to review again.
        $this->files->discard(...$old);

        if ($review !== null) {
            $this->notifier->moved($review);
        }

        return $saved;
    }

    /**
     * @throws RequestRefused receipt_missing, line_estimate, receipt_unreadable, receipt_too_large, invoice_unreadable (the
     *                        UnreadableCfdi as its previous), invoice_other_company, invoice_used, invoice_short or receipt_used
     */
    public function handle(string $lineId, ?string $xml, ?string $pdf, ?string $photo): ExpenseLine
    {
        $line = ExpenseLine::query()->findOrFail($lineId);

        if ($xml === null && $pdf === null && $photo === null) {
            throw new RequestRefused('receipt_missing');
        }

        if ($line->phase !== LinePhase::Actual) {
            throw new RequestRefused('line_estimate');
        }

        $employeeId = ExpenseRequest::query()->findOrFail($line->request_id)->employee_id;
        // Read once: what is stored is exactly what the reader checked.
        $xml = $xml === null ? null : ReceiptFiles::bytesOf($xml);
        $invoice = $xml === null ? null : $this->checkedInvoice($line, $employeeId, $xml);
        $fingerprint = $invoice === null ? hash('sha256', ReceiptFiles::bytesOf($photo ?? $pdf ?? '')) : null;
        $stored = [];
        // Where the SAT is switched off it is never asked: the invoice stays «no consultado» (null), never pending forever.
        $asksSat = config()->boolean('expenses.sat_enabled');

        try {
            // Stored inside the transaction: a rollback gives the quota back, and the files are deleted after it.
            $saved = DB::transaction(function () use ($line, $employeeId, $invoice, $fingerprint, $asksSat, $xml, $pdf, $photo, &$stored): ExpenseLine {
                $xmlPath = $xml === null ? null : $stored[] = $this->files->keepXml($xml, $line->tenant_id);
                $pdfPath = $pdf === null ? null : $stored[] = $this->files->keepPdf($pdf, $line->tenant_id);
                $photoPath = $photo === null ? null : $stored[] = $this->files->keepPhoto($photo, $line->tenant_id);
                // Once its content proved it is a receipt: what it is wins over whether it was used.
                $fingerprint === null ?: $this->refuseUsed($line, $fingerprint);

                $line->forceFill([
                    'xml_path' => $xmlPath,
                    'pdf_path' => $pdfPath,
                    'photo_path' => $photoPath,
                    'deductible' => $invoice !== null,
                    'status' => LineStatus::Pending,
                    'rejection_reason' => null,
                    // An invoice keeps only the mark of the category's cap; the no-invoice cap is for what has none.
                    'exceeds_policy' => $line->exceeds_policy || ($invoice === null && $this->aboveNoInvoiceCap($line, $employeeId)),
                    // A receipt that replaces an invoice keeps nothing of it.
                    'cfdi_uuid' => $invoice?->uuid,
                    'receipt_sha256' => $fingerprint,
                    'issuer_rfc' => $invoice?->issuerRfc,
                    'issuer_name' => $invoice?->issuerName,
                    'receiver_rfc' => $invoice?->receiverRfc,
                    'cfdi_total_cents' => $invoice?->totalCents,
                    'cfdi' => $invoice?->breakdown?->toArray(),
                    'sat_status' => $invoice !== null && $asksSat ? SatStatus::Pending : null,
                    'sat_checked_at' => null,
                ])->save();

                Log::info('expenses.receipt_attached', ['line_id' => $line->id, 'request_id' => $line->request_id, 'files' => count($stored), 'deductible' => $line->deductible, 'exceeds_policy' => $line->exceeds_policy]);

                return $line;
            });
        } catch (UniqueConstraintViolationException $violation) {
            // Another line took the invoice between the check and the save: the transaction (a savepoint inside the
            // request's) is already rolled back, so the request's can still answer. Any other index is not this.
            $this->files->delete(...$stored);

            throw match ($violation->index) {
                'expense_lines_cfdi_once' => new RequestRefused('invoice_used'),
                'expense_lines_receipt_once' => new RequestRefused('receipt_used'),
                default => $violation,
            };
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

        // The line's own invoice, sent again (with the PDF it lacked), is still its own; a voided line holds none.
        if (ExpenseLine::query()->where('cfdi_uuid', $invoice->uuid)->whereNull('voided_at')->whereKeyNot($line->id)->exists()) {
            throw new RequestRefused('invoice_used');
        }

        if ($line->amount_cents > $invoice->totalCents) {
            throw new RequestRefused('invoice_short');
        }

        return $invoice;
    }

    /**
     * The same receipt without invoice (its SHA-256 as it came; a photo is re-encoded after) never proves two live lines of
     * the company: the same ticket never pays twice (money M6). The photo speaks for the line when both come.
     * ponytail: exact bytes only; another photo of the same ticket is a new file, left to whoever reviews it.
     *
     * @throws RequestRefused receipt_used
     */
    private function refuseUsed(ExpenseLine $line, string $fingerprint): void
    {
        if (ExpenseLine::query()->where('receipt_sha256', $fingerprint)->whereNull('voided_at')->whereKeyNot($line->id)->exists()) {
            throw new RequestRefused('receipt_used');
        }
    }

    /**
     * Past the cap of one receipt without invoice, or taking its request past what it may add up without invoice (C-17);
     * never what the company wallet paid (C-27).
     */
    private function aboveNoInvoiceCap(ExpenseLine $line, string $employeeId): bool
    {
        return $line->paid_with !== PaidWith::CompanyWallet && ($this->policies->for([$employeeId])[$employeeId] ?? new PolicyTerms)->overWithoutInvoice($line->amount_cents, ExpenseLine::withoutInvoiceIn($line->request_id, $line->id));
    }
}
