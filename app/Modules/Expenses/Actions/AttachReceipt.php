<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Data\LineFacts;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Jobs\VerifyCfdi;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\LineTerms;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Expenses\Support\ReceiptIntake;
use App\Modules\Expenses\Support\RequestLock;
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
 * deductible. Past the policy the line is marked, never refused: the mark is read again with each receipt (LineTerms). The files arrive as the paths of
 * the uploads the request already received (Actions never touch HTTP), and nothing stays on the disk when the line is not
 * saved. Only what was spent takes a receipt, never an estimate. From the portal (`replace()`) the person gives the receipt
 * of a line of their own advance still being proven, or of one accounting rejected; the old files go once the new are kept.
 */
final readonly class AttachReceipt
{
    public function __construct(
        private ReceiptFiles $files,
        private ReceiptIntake $intake,
        private PolicyResolver $policies,
        private ExpenseNotifier $notifier,
    ) {}

    /**
     * The receipt the person gives from their portal for a line of theirs: one of their released advance, or one accounting
     * rejected while it reviews. The line waits for accounting again, who is told so; the files of the receipt it had go,
     * with their room. A rejected one no longer goes through the proof: past the policy with its new receipt, it is never
     * reviewed again without why (C-17; the one written now over the one it had). Of an advance still being proven, the why
     * is asked as its proof is sent (P14).
     *
     * @throws ModelNotFoundException<ExpenseLine|ExpenseRequest> when the line is not of a request of this person
     * @throws RequestRefused line_closed, overrun_reason_missing, or what `handle()` refuses
     */
    public function replace(string $lineId, string $employeeId, ?string $xml, ?string $pdf, ?string $photo, ?string $overrunReason = null): ExpenseLine
    {
        $requestId = ExpenseLine::query()->findOrFail($lineId, ['request_id'])->request_id;
        ExpenseRequest::query()->where('employee_id', $employeeId)->findOrFail($requestId, ['id']);
        $old = [];
        $review = null;

        $saved = DB::transaction(function () use ($lineId, $requestId, $employeeId, $xml, $pdf, $photo, $overrunReason, &$old, &$review): ExpenseLine {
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
                // Asked before anything is stored, as its new receipt will be read (handle()).
                $this->explained($line, $employeeId, $xml !== null, $overrunReason);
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
        $invoice = $xml === null ? null : $this->intake->invoice($xml, $employeeId);
        $fingerprint = $this->intake->fingerprint($invoice, $pdf, $photo);
        $stored = [];
        // Where the SAT is switched off it is never asked: the invoice stays «no consultado» (null), never pending forever.
        $asksSat = config()->boolean('expenses.sat_enabled');

        try {
            // Stored inside the transaction: a rollback gives the quota back, and the files are deleted after it.
            $saved = DB::transaction(function () use ($line, $employeeId, $invoice, $fingerprint, $asksSat, $xml, $pdf, $photo, &$stored): ExpenseLine {
                // Held until the end, its lock taken first: nobody else keeps the invoice while it is checked and kept.
                $invoice === null ?: $this->claimInvoice($line, $employeeId, $invoice);
                $paths = $this->intake->store($line->tenant_id, $xml, $pdf, $photo, $stored);
                // Once its content proved it is a receipt: what it is wins over whether it was used.
                $fingerprint === null ?: $this->intake->claimReceipt($line->tenant_id, $fingerprint, [$line->id]);

                $line->forceFill([
                    'xml_path' => $paths['xml'],
                    'pdf_path' => $paths['pdf'],
                    'photo_path' => $paths['photo'],
                    'deductible' => $invoice !== null,
                    'status' => LineStatus::Pending,
                    'rejection_reason' => null,
                    // Waiting for accounting again: reviewed by nobody yet (C-29).
                    'reviewed_at' => null,
                    // Read again with each receipt: an invoice is held only to the cap of its category, a ticket also to the caps
                    // without invoice, counting what its request has without one before it (C-17, C-27).
                    'exceeds_policy' => LineTerms::flags(
                        $this->policies->for([$employeeId])[$employeeId] ?? new PolicyTerms,
                        new LineFacts($line->category_id, $line->amount_cents, true, $invoice !== null, $line->paid_with),
                        ExpenseLine::withoutInvoiceBefore($line),
                    )['exceeds'],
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

    /**
     * Why a rejected line goes past the policy with the receipt that replaces it, kept on it.
     *
     * @throws RequestRefused overrun_reason_missing
     */
    private function explained(ExpenseLine $line, string $employeeId, bool $invoiced, ?string $overrunReason): void
    {
        $facts = new LineFacts($line->category_id, $line->amount_cents, true, $invoiced, $line->paid_with);

        if (! LineTerms::flags($this->policies->for([$employeeId])[$employeeId] ?? new PolicyTerms, $facts, ExpenseLine::withoutInvoiceBefore($line))['needsWhy']) {
            return;
        }

        $written = trim($overrunReason ?? '');
        $line->forceFill(['overrun_reason' => $written === '' ? ($line->overrun_reason ?? throw new RequestRefused('overrun_reason_missing')) : $written])->save();
    }

    /** The invoice, once nobody else holds it and it is enough for the line: checked before anything is stored. */
    private function claimInvoice(ExpenseLine $line, string $employeeId, CfdiFacts $invoice): void
    {
        $this->intake->claimInvoice($line->tenant_id, $invoice->uuid, $employeeId, [$line->id]);

        if ($line->amount_cents > $invoice->totalCents) {
            throw new RequestRefused('invoice_short');
        }
    }
}
