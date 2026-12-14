<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\DraftsToSend;
use App\Modules\Expenses\Data\LineFacts;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Exceptions\DraftsRefused;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Jobs\VerifyCfdi;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\CenterAccess;
use App\Modules\Expenses\Support\LineTerms;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Expenses\Support\ReceiptIntake;
use App\Modules\Expenses\Support\ReceiptLock;
use App\Modules\Expenses\Support\RequestOpener;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The person asks to be reimbursed for expenses they kept (plan «Por enviar», §3): from 1 to 20, with a reason and maybe a
 * project, in one request opened as any other (RequestOpener), from the oldest day spent to the newest. Each line keeps
 * the id of its expense, its files and its invoice, and the expenses go, all in one transaction. Each expense is checked
 * again as it is sent: it has its receipt, its category is in use, its invoice is to the company of the person's work
 * center now (C-07) and nobody else holds its invoice or ticket, and past the policy in force it says why (C-17), the cap
 * without invoice of the request counted in the order spent_on, created_at, id. Whatever fails, of every expense at once,
 * is refused by its id (DraftsRefused). Frozen while the person's work center has Gastos off. The reason, the descriptions
 * and the reasons past the policy never reach the logs.
 */
final readonly class SendReimbursement
{
    public function __construct(
        private CenterAccess $access,
        private PolicyResolver $policies,
        private RequestOpener $opener,
        private ReceiptIntake $intake,
    ) {}

    /**
     * @throws RequestRefused center_disabled, no_lines, too_many_lines, project_unavailable or draft_gone (one of them is
     *                        not an expense the person keeps)
     * @throws DraftsRefused receipt_missing, category_unavailable, invoice_other_company, invoice_used, receipt_used or
     *                       overrun_reason_missing, by the id of each expense
     */
    public function handle(DraftsToSend $sending): ExpenseRequest
    {
        $ids = array_values(array_unique($sending->draftIds));

        $refusal = match (true) { // @pest-mutate-ignore: TrueToFalse
            $ids === [] => 'no_lines',
            count($ids) > AddProofLine::MOST_LINES => 'too_many_lines',
            $sending->projectId !== null && ! ExpenseProject::query()->whereKey($sending->projectId)->whereNull('archived_at')->exists() => 'project_unavailable',
            default => null,
        };

        if ($refusal !== null) {
            throw new RequestRefused($refusal);
        }

        $asksSat = config()->boolean('expenses.sat_enabled');
        [$request, $lines] = DB::transaction(function () use ($sending, $ids, $asksSat): array {
            PersonLock::of($sending->employeeId);

            if (! $this->access->enabledFor($sending->employeeId)) {
                throw new RequestRefused('center_disabled');
            }

            $drafts = ExpenseDraft::query()->where('employee_id', $sending->employeeId)->whereKey($ids)
                ->orderBy('spent_on')->orderBy('created_at')->orderBy('id')->lockForUpdate()->get();

            if ($drafts->count() !== count($ids)) {
                throw new RequestRefused('draft_gone');
            }

            $tenantId = $drafts->firstOrFail()->tenant_id;
            // Whoever moves an invoice or a ticket to its line stops whoever checks it at the same time (§4).
            ReceiptLock::of($tenantId, ...$drafts->map(fn (ExpenseDraft $draft): ?string => $draft->cfdi_uuid ?? $draft->receipt_sha256)->all());
            $kept = $this->kept($sending, $drafts, $ids);
            $request = $this->opener->open(
                kind: RequestKind::Reimbursement,
                employeeId: $sending->employeeId,
                reason: $sending->reason,
                projectId: $sending->projectId,
                startsOn: $drafts->firstOrFail()->spent_on,
                endsOn: $drafts->reverse()->firstOrFail()->spent_on,
                amountCents: array_sum($drafts->map(fn (ExpenseDraft $draft): int => $draft->amount_cents)->all()),
                today: CarbonImmutable::now(config()->string('app.display_timezone'))->startOfDay(),
            );
            $lines = $this->lines($request, $drafts, $kept, $asksSat);
            ExpenseDraft::query()->whereKey($ids)->delete();

            return [$request, $lines];
        });

        // Nothing waits for the SAT: it is asked once the request is committed, and only where it is switched on.
        foreach ($lines as $line) {
            if ($line->sat_status === SatStatus::Pending) {
                VerifyCfdi::dispatch($line->tenant_id, $line->id);
            }
        }

        Log::info('expenses.request_submitted', [
            'request_id' => $request->id,
            'employee_id' => $request->employee_id,
            'kind' => $request->kind->value,
            'status' => $request->status->value,
            'lines' => count($lines),
            'required_levels' => $request->required_levels,
        ]);
        $this->opener->announce($request);

        return $request;
    }

    /**
     * What each expense says of the policy in force, checked again as it is sent: its mark and why it goes past (the one
     * written now over the one it kept), by its id. Every expense that cannot be sent is refused at once.
     *
     * @param  Collection<int, ExpenseDraft>  $drafts  in the order of the request
     * @param  list<string>  $ids
     * @return array<string, array{exceeds: bool, why: ?string}>
     */
    private function kept(DraftsToSend $sending, Collection $drafts, array $ids): array
    {
        $terms = $this->policies->for([$sending->employeeId])[$sending->employeeId] ?? new PolicyTerms;
        $company = $this->intake->companyRfc($sending->employeeId);
        $inUse = ExpenseCategory::query()->whereKey($drafts->pluck('category_id')->all())->whereNull('archived_at')->pluck('id')->all();
        $rest = 0;
        $kept = [];
        $refusals = [];

        foreach ($drafts as $draft) {
            $ticket = $draft->cfdi_uuid === null;
            $facts = new LineFacts($draft->category_id, $draft->amount_cents, $draft->xml_path !== null || $draft->pdf_path !== null || $draft->photo_path !== null, ! $ticket);
            $exceeds = LineTerms::flags($terms, $facts, $rest)['exceeds'];
            $rest += LineTerms::counted($facts);
            $why = self::written($sending->overrunReasons[$draft->id] ?? null) ?? self::written($draft->overrun_reason);
            $kept[$draft->id] = ['exceeds' => $exceeds, 'why' => $why];

            $refusal = match (true) { // @pest-mutate-ignore: TrueToFalse
                $draft->xml_path === null && $draft->pdf_path === null && $draft->photo_path === null => 'receipt_missing',
                ! in_array($draft->category_id, $inUse, true) => 'category_unavailable',
                ! $ticket && $draft->receiver_rfc !== $company => 'invoice_other_company',
                default => $this->held($draft, $ids) ?? ($exceeds && $why === null ? 'overrun_reason_missing' : null),
            };

            if ($refusal !== null) {
                $refusals[] = ['id' => $draft->id, 'reason' => $refusal];
            }
        }

        if ($refusals !== []) {
            throw new DraftsRefused($refusals);
        }

        return $kept;
    }

    /**
     * Who else of the company holds its invoice or its ticket, but the expenses being sent: invoice_used, receipt_used, or
     * nobody (null). Its lock is already held.
     *
     * @param  list<string>  $ids
     */
    private function held(ExpenseDraft $draft, array $ids): ?string
    {
        try {
            if ($draft->cfdi_uuid !== null) {
                $this->intake->checkInvoice($draft->tenant_id, $draft->cfdi_uuid, $draft->employee_id, $ids);
            } elseif ($draft->receipt_sha256 !== null) {
                $this->intake->checkReceipt($draft->tenant_id, $draft->receipt_sha256, $ids);
            }
        } catch (RequestRefused $held) {
            return $held->reason;
        }

        return null;
    }

    /**
     * Each expense as a line of the request, under its own id. A unique index that still finds its invoice or its ticket
     * in a live line refuses that expense as held, never as a failure: every one is tried before refusing them.
     *
     * @param  Collection<int, ExpenseDraft>  $drafts  in the order of the request
     * @param  array<string, array{exceeds: bool, why: ?string}>  $kept
     * @return list<ExpenseLine>
     */
    private function lines(ExpenseRequest $request, Collection $drafts, array $kept, bool $asksSat): array
    {
        $lines = [];
        $refusals = [];

        foreach ($drafts as $draft) {
            try {
                // Its own savepoint: a violation rolls back this line alone, and the transaction can still go on.
                $lines[] = DB::transaction(fn (): ExpenseLine => $this->line($request, $draft, $kept[$draft->id], $asksSat));
            } catch (UniqueConstraintViolationException $violation) {
                $refusals[] = ['id' => $draft->id, 'reason' => match ($violation->index) {
                    'expense_lines_cfdi_once' => 'invoice_used',
                    'expense_lines_receipt_once' => 'receipt_used',
                    default => throw $violation,
                }];
            }
        }

        if ($refusals !== []) {
            throw new DraftsRefused($refusals);
        }

        return $lines;
    }

    /** @param  array{exceeds: bool, why: ?string}  $kept */
    private function line(ExpenseRequest $request, ExpenseDraft $draft, array $kept, bool $asksSat): ExpenseLine
    {
        $line = new ExpenseLine;
        $line->forceFill([
            'id' => $draft->id,
            'tenant_id' => $request->tenant_id,
            'request_id' => $request->id,
            'phase' => LinePhase::Actual,
            'category_id' => $draft->category_id,
            'amount_cents' => $draft->amount_cents,
            'spent_on' => $draft->spent_on->toDateString(),
            'description' => $draft->description,
            'overrun_reason' => $kept['why'],
            'exceeds_policy' => $kept['exceeds'],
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
            'sat_status' => $draft->cfdi_uuid !== null && $asksSat ? SatStatus::Pending : null,
        ])->save();

        return $line;
    }

    private static function written(?string $reason): ?string
    {
        $written = trim($reason ?? '');

        return $written === '' ? null : $written;
    }
}
