<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\LineFacts;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Support\CenterAccess;
use App\Modules\Expenses\Support\LineTerms;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Expenses\Support\ReceiptIntake;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The receipt of an expense the person keeps to ask for later (plan «Por enviar», §3): one it waited for, or another
 * instead of the one it had, whose files go once the new ones are kept, with their room. Its invoice is held for the whole
 * company (C-08) and must be at least the amount of the expense; its category stays the one the person chose. Its own
 * invoice or ticket, sent again, is still its own. The mark of the policy is worked out again, never added to the one it
 * had: an invoice that comes takes off the mark of a ticket past the cap without invoice. It counts as the person changing
 * it, so the cleanup of 90 days starts over and any warning of it no longer holds. Frozen while the person's work center
 * has Gastos off.
 */
final readonly class AttachDraftReceipt
{
    public function __construct(
        private CenterAccess $access,
        private PolicyResolver $policies,
        private ReceiptIntake $intake,
        private ReceiptFiles $files,
    ) {}

    /**
     * @throws ModelNotFoundException<ExpenseDraft> when the expense is not one this person keeps
     * @throws RequestRefused center_disabled, receipt_missing, invoice_unreadable (the UnreadableCfdi as its previous),
     *                        invoice_other_company, invoice_used, invoice_pending, invoice_held, invoice_short, receipt_used,
     *                        receipt_unreadable or receipt_too_large
     */
    public function handle(string $draftId, string $employeeId, ?string $xml, ?string $pdf, ?string $photo): ExpenseDraft
    {
        $stored = [];
        $old = [];

        try {
            $draft = DB::transaction(function () use ($draftId, $employeeId, $xml, $pdf, $photo, &$stored, &$old): ExpenseDraft {
                // Held until the end, and taken before anything is checked (the person, then the receipt).
                PersonLock::of($employeeId);
                $draft = ExpenseDraft::query()->where('employee_id', $employeeId)->findOrFail($draftId);

                if (! $this->access->enabledFor($employeeId)) {
                    throw new RequestRefused('center_disabled');
                }

                if ($xml === null && $pdf === null && $photo === null) {
                    throw new RequestRefused('receipt_missing');
                }

                // Read once: what is stored is exactly what the reader checked.
                $xml = $xml === null ? null : ReceiptFiles::bytesOf($xml);
                $invoice = $xml === null ? null : $this->intake->invoice($xml, $employeeId);

                if ($invoice !== null) {
                    $this->intake->claimInvoice($draft->tenant_id, $invoice->uuid, $employeeId, [$draft->id]);

                    if ($draft->amount_cents > $invoice->totalCents) {
                        throw new RequestRefused('invoice_short');
                    }
                }

                $fingerprint = $this->intake->fingerprint($invoice, $pdf, $photo);
                $paths = $this->intake->store($draft->tenant_id, $xml, $pdf, $photo, $stored);
                // Once its content proved it is a receipt: what it is wins over whether it was used.
                $fingerprint === null ?: $this->intake->claimReceipt($draft->tenant_id, $fingerprint, [$draft->id]);
                $old = array_values(array_filter([$draft->xml_path, $draft->pdf_path, $draft->photo_path]));
                $terms = $this->policies->for([$employeeId])[$employeeId] ?? new PolicyTerms;

                $draft->forceFill([
                    'xml_path' => $paths['xml'],
                    'pdf_path' => $paths['pdf'],
                    'photo_path' => $paths['photo'],
                    'deductible' => $invoice !== null,
                    'exceeds_policy' => LineTerms::flags($terms, new LineFacts($draft->category_id, $draft->amount_cents, true, $invoice !== null), 0)['exceeds'],
                    // A receipt that replaces an invoice keeps nothing of it.
                    'cfdi_uuid' => $invoice?->uuid,
                    'receipt_sha256' => $fingerprint,
                    'issuer_rfc' => $invoice?->issuerRfc,
                    'issuer_name' => $invoice?->issuerName,
                    'receiver_rfc' => $invoice?->receiverRfc,
                    'cfdi_total_cents' => $invoice?->totalCents,
                    'cfdi' => $invoice?->breakdown?->toArray(),
                    'touched_at' => now(),
                    'prune_warned_at' => null,
                ])->save();

                return $draft;
            });
        } catch (Throwable $failure) {
            // The files went in inside the transaction: its rollback gave their room back, the files go now.
            $this->files->delete(...$stored);

            throw $failure;
        }

        // Kept for good: the old receipt goes, and its room is given back.
        $this->files->discard(...$old);
        Log::info('expenses.draft_receipt_attached', ['draft_id' => $draft->id, 'files' => count($stored), 'deductible' => $draft->deductible, 'exceeds_policy' => $draft->exceeds_policy]);

        return $draft;
    }
}
