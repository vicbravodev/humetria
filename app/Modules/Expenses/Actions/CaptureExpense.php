<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Data\LineFacts;
use App\Modules\Expenses\Exceptions\AlreadySent;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\CategorySuggestion;
use App\Modules\Expenses\Support\CenterAccess;
use App\Modules\Expenses\Support\LineTerms;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Expenses\Support\ReceiptIntake;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A person keeps what they spent to ask for it later («Por enviar», plan §3): its category (left empty, the one its invoice
 * says), the amount, the day (never after today in Mexico City), and its receipt or none yet. Its invoice or ticket is held
 * for the whole company from now on (C-08). Above the cap of its category, and with a ticket above a cap without invoice,
 * it is marked, never refused; why may be written now or when it is asked for. It is kept under the id the phone gave it,
 * looked up first under the person's lock: a retry gives back what was kept, and one that comes once it was sent says so.
 * Only people of a work center with Gastos on keep expenses (frozen otherwise), at most 50 each. The description and why it
 * went past the policy never reach the logs.
 */
final readonly class CaptureExpense
{
    public function __construct(
        private CenterAccess $access,
        private CurrentTenant $tenant,
        private PolicyResolver $policies,
        private ReceiptIntake $intake,
        private ReceiptFiles $files,
    ) {}

    /**
     * `$fromQueue` says it waited on the phone, without signal, as «Por subir» (§6b): only the log tells it.
     *
     * @throws ModelNotFoundException<ExpenseDraft> when `$id` is of an expense or a line of someone else, of any company
     * @throws AlreadySent when `$id` is of a line of the person: it was sent, or moved to an advance
     * @throws RequestRefused center_disabled, spent_on_missing, spent_on_future, amount_not_positive, category_missing,
     *                        category_unavailable, too_many_drafts, invoice_unreadable (the UnreadableCfdi as its previous),
     *                        invoice_other_company, invoice_used, invoice_pending, invoice_held, invoice_short, receipt_used,
     *                        receipt_unreadable or receipt_too_large
     */
    public function handle(string $id, string $employeeId, LineDraft $draft, bool $fromQueue = false): ExpenseDraft
    {
        $stored = [];

        try {
            $saved = DB::transaction(function () use ($id, $employeeId, $draft, &$stored): ExpenseDraft {
                // Held until the end, and taken before anything is checked: two captures of one id never both keep it.
                PersonLock::of($employeeId);

                return $this->kept($id, $employeeId) ?? $this->capture($id, $employeeId, $draft, $stored);
            });
        } catch (UniqueConstraintViolationException $violation) {
            $this->files->delete(...$stored);

            // Someone else took the id between its look-up and the save: it is theirs, never this person's.
            throw $violation->index === 'expense_drafts_pkey' ? (new ModelNotFoundException)->setModel(ExpenseDraft::class, [$id]) : $violation;
        } catch (Throwable $failure) {
            // The files went in inside the transaction: its rollback gave their room back, the files go now.
            $this->files->delete(...$stored);

            throw $failure;
        }

        if ($saved->wasRecentlyCreated) {
            Log::info('expenses.draft_captured', ['draft_id' => $saved->id, 'employee_id' => $employeeId, 'has_receipt' => $draft->hasReceipt(), 'exceeds_policy' => $saved->exceeds_policy, 'from_queue' => $fromQueue]);
        }

        return $saved;
    }

    /** What the person already keeps under `$id`; whatever else has it is either sent, or someone else's. */
    private function kept(string $id, string $employeeId): ?ExpenseDraft
    {
        // Ids are unique across companies: looked up in all of them, so another company's is never taken for free.
        $draft = ExpenseDraft::query()->withoutGlobalScopes()->find($id);

        if ($draft !== null) {
            return $draft->employee_id === $employeeId ? $draft : throw (new ModelNotFoundException)->setModel(ExpenseDraft::class, [$id]);
        }

        $line = ExpenseLine::query()->withoutGlobalScopes()->find($id, ['id', 'request_id']);

        if ($line === null) {
            return null;
        }

        throw ExpenseRequest::query()->whereKey($line->request_id)->where('employee_id', $employeeId)->exists()
            ? new AlreadySent($line->request_id)
            : (new ModelNotFoundException)->setModel(ExpenseDraft::class, [$id]);
    }

    /**
     * @param  list<string>  $stored  the paths of the files kept so far, for the caller to delete on a rollback
     *
     * @param-out list<string>  $stored
     */
    private function capture(string $id, string $employeeId, LineDraft $draft, array &$stored): ExpenseDraft
    {
        if (! $this->access->enabledFor($employeeId)) {
            throw new RequestRefused('center_disabled');
        }

        $spentOn = $draft->spentOn?->toDateString() ?? throw new RequestRefused('spent_on_missing');

        if ($spentOn > CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString()) {
            throw new RequestRefused('spent_on_future');
        }

        if ($draft->amountCents <= 0) {
            throw new RequestRefused('amount_not_positive');
        }

        // Read once: what is stored is exactly what the reader checked.
        $xml = $draft->xml === null ? null : ReceiptFiles::bytesOf($draft->xml);
        $invoice = $xml === null ? null : $this->intake->invoice($xml, $employeeId);
        $categoryId = $this->categoryOf($draft, $invoice);

        if (ExpenseDraft::query()->where('employee_id', $employeeId)->count() >= ExpenseDraft::MOST_PENDING) {
            throw new RequestRefused('too_many_drafts');
        }

        $tenantId = $this->tenant->id();

        if ($invoice !== null) {
            $this->intake->claimInvoice($tenantId, $invoice->uuid, $employeeId, []);

            if ($draft->amountCents > $invoice->totalCents) {
                throw new RequestRefused('invoice_short');
            }
        }

        $fingerprint = $this->intake->fingerprint($invoice, $draft->pdf, $draft->photo);
        $paths = $this->intake->store($tenantId, $xml, $draft->pdf, $draft->photo, $stored);
        // Once its content proved it is a receipt: what it is wins over whether it was used.
        $fingerprint === null ?: $this->intake->claimReceipt($tenantId, $fingerprint, []);
        $terms = $this->policies->for([$employeeId])[$employeeId] ?? new PolicyTerms;
        $description = trim($draft->description ?? '');
        $reason = trim($draft->overrunReason ?? '');

        return ExpenseDraft::query()->forceCreate([
            'id' => $id,
            'tenant_id' => $tenantId,
            'employee_id' => $employeeId,
            'category_id' => $categoryId,
            'amount_cents' => $draft->amountCents,
            'spent_on' => $spentOn,
            'description' => $description === '' ? null : $description,
            'overrun_reason' => $reason === '' ? null : $reason,
            // What goes in a request with it is unknown yet: only its own cap without invoice counts now.
            'exceeds_policy' => LineTerms::flags($terms, new LineFacts($categoryId, $draft->amountCents, $draft->hasReceipt(), $invoice !== null), 0)['exceeds'],
            'deductible' => $invoice !== null,
            'cfdi_uuid' => $invoice?->uuid,
            'issuer_rfc' => $invoice?->issuerRfc,
            'issuer_name' => $invoice?->issuerName,
            'receiver_rfc' => $invoice?->receiverRfc,
            'cfdi_total_cents' => $invoice?->totalCents,
            'cfdi' => $invoice?->breakdown?->toArray(),
            'receipt_sha256' => $fingerprint,
            'xml_path' => $paths['xml'],
            'pdf_path' => $paths['pdf'],
            'photo_path' => $paths['photo'],
            'touched_at' => now(),
        ]);
    }

    /** The category the person chose, or the one its invoice says; in use either way. */
    private function categoryOf(LineDraft $draft, ?CfdiFacts $invoice): string
    {
        $categoryId = $draft->categoryId !== '' ? $draft->categoryId : ($invoice === null ? null : CategorySuggestion::for($invoice));

        if ($categoryId === null) {
            throw new RequestRefused('category_missing');
        }

        if (! ExpenseCategory::query()->whereKey($categoryId)->whereNull('archived_at')->exists()) {
            throw new RequestRefused('category_unavailable');
        }

        return $categoryId;
    }
}
