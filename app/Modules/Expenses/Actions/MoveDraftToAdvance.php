<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Jobs\VerifyCfdi;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\CenterAccess;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Expenses\Support\ReceiptIntake;
use App\Modules\Expenses\Support\ReceiptLock;
use App\Modules\Expenses\Support\RequestLock;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The person moves an expense they kept to their advance whose money was given (plan «Por enviar», §3 and §8): it becomes
 * a line of what was really spent, under the same id, with the same files and the same invoice, and the expense goes, in
 * one transaction; its invoice or ticket changes table inside its lock, so nobody else takes it meanwhile. How it was paid
 * is said now (C-27; own money when not). Checked again as it moves: its category in use, its invoice to the company of
 * the person's work center now (C-07). Past the policy it is marked, never refused for not saying why: the why written now,
 * or the one it kept, goes with it, and the one missing is asked when the proof is sent (P14, SubmitProof); without its
 * receipt yet, only the cap of its category marks it. Frozen while the person's work center has Gastos off. The description
 * and why never reach the logs.
 */
final readonly class MoveDraftToAdvance
{
    public function __construct(
        private CenterAccess $access,
        private PolicyResolver $policies,
        private ReceiptIntake $intake,
    ) {}

    /**
     * @param  ?string  $overrunReason  why it goes past the policy, written now: over the one it kept
     *
     * @throws ModelNotFoundException<ExpenseDraft|ExpenseRequest> when the expense or the advance is not this person's
     * @throws RequestRefused center_disabled, line_closed, too_many_lines, category_unavailable, invoice_other_company,
     *                        invoice_used or receipt_used
     */
    public function handle(string $draftId, string $employeeId, string $requestId, ?PaidWith $paidWith = null, ?string $overrunReason = null): ExpenseLine
    {
        $line = DB::transaction(function () use ($draftId, $employeeId, $requestId, $paidWith, $overrunReason): ExpenseLine {
            PersonLock::of($employeeId);
            $draft = ExpenseDraft::query()->where('employee_id', $employeeId)->findOrFail($draftId);
            ExpenseRequest::query()->where('employee_id', $employeeId)->findOrFail($requestId, ['id']);
            RequestLock::of($requestId);
            $request = ExpenseRequest::query()->lockForUpdate()->findOrFail($requestId);
            ReceiptLock::of($draft->tenant_id, $draft->cfdi_uuid ?? $draft->receipt_sha256);

            if (! $this->access->enabledFor($employeeId)) {
                throw new RequestRefused('center_disabled');
            }

            $this->check($draft, $request, $employeeId);
            $paidWith ??= PaidWith::Own;
            $receipt = $draft->xml_path !== null || $draft->pdf_path !== null || $draft->photo_path !== null;
            $terms = $this->policies->for([$employeeId])[$employeeId] ?? new PolicyTerms;
            // Without its receipt yet it is not known whether an invoice comes: only the cap of its category counts. The
            // company wallet has no invoice of each load and is never held to the caps without one (C-27).
            $exceeds = $terms->exceeds($draft->category_id, $draft->amount_cents, $receipt && $draft->cfdi_uuid === null && $paidWith !== PaidWith::CompanyWallet, ExpenseLine::withoutInvoiceUpTo($requestId, $draft->spent_on));
            // Why it goes past is kept only when written: it is asked once the proof is sent (P14), never here.
            $why = self::written($overrunReason) ?? self::written($draft->overrun_reason);

            $line = new ExpenseLine;
            $line->forceFill([
                'id' => $draft->id,
                'tenant_id' => $request->tenant_id,
                'request_id' => $request->id,
                'phase' => LinePhase::Actual,
                'paid_with' => $paidWith,
                'category_id' => $draft->category_id,
                'amount_cents' => $draft->amount_cents,
                'spent_on' => $draft->spent_on->toDateString(),
                'description' => $draft->description,
                'overrun_reason' => $why,
                'exceeds_policy' => $exceeds,
                'deductible' => $draft->deductible,
                'cfdi_uuid' => $draft->cfdi_uuid,
                'receipt_sha256' => $draft->receipt_sha256,
                'issuer_rfc' => $draft->issuer_rfc,
                'issuer_name' => $draft->issuer_name,
                'receiver_rfc' => $draft->receiver_rfc,
                'cfdi_total_cents' => $draft->cfdi_total_cents,
                'cfdi' => $draft->cfdi,
                'xml_path' => $draft->xml_path,
                'pdf_path' => $draft->pdf_path,
                'photo_path' => $draft->photo_path,
                // Where the SAT is switched off it is never asked: the invoice stays «no consultado» (null).
                'sat_status' => $draft->cfdi_uuid !== null && config()->boolean('expenses.sat_enabled') ? SatStatus::Pending : null,
            ])->save();
            $draft->delete();

            return $line;
        });

        // Nothing waits for the SAT: it is asked once the line is committed, and only where it is switched on.
        if ($line->sat_status === SatStatus::Pending) {
            VerifyCfdi::dispatch($line->tenant_id, $line->id);
        }

        Log::info('expenses.draft_moved', ['draft_id' => $draftId, 'request_id' => $line->request_id, 'line_id' => $line->id]);

        return $line;
    }

    private function check(ExpenseDraft $draft, ExpenseRequest $request, string $employeeId): void
    {
        if ($request->kind !== RequestKind::Advance || $request->status !== RequestStatus::Released) {
            throw new RequestRefused('line_closed');
        }

        if (ExpenseLine::query()->where('request_id', $request->id)->where('phase', LinePhase::Actual)->count() >= AddProofLine::MOST_LINES) {
            throw new RequestRefused('too_many_lines');
        }

        if (! ExpenseCategory::query()->whereKey($draft->category_id)->whereNull('archived_at')->exists()) {
            throw new RequestRefused('category_unavailable');
        }

        if ($draft->cfdi_uuid !== null && $draft->receiver_rfc !== $this->intake->companyRfc($employeeId)) {
            throw new RequestRefused('invoice_other_company');
        }

        // Nobody else of the company holds its invoice or its ticket, but the expense that moves.
        if ($draft->cfdi_uuid !== null) {
            $this->intake->checkInvoice($draft->tenant_id, $draft->cfdi_uuid, $employeeId, [$draft->id]);
        } elseif ($draft->receipt_sha256 !== null) {
            $this->intake->checkReceipt($draft->tenant_id, $draft->receipt_sha256, [$draft->id]);
        }
    }

    private static function written(?string $reason): ?string
    {
        $written = trim($reason ?? '');

        return $written === '' ? null : $written;
    }
}
