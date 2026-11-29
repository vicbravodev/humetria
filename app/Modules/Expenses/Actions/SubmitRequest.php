<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Data\RequestDraft;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\ApprovalChain;
use App\Modules\Expenses\Support\CategorySuggestion;
use App\Modules\Expenses\Support\CenterAccess;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A person asks for an advance (diseño §5.1), with its lines estimated, or for a reimbursement, with what was spent and the
 * receipt of each line (AttachReceipt), all saved together or not at all. It is born with the first manager of their chain
 * who can take it, with the levels of the company frozen (one more above the threshold); with nobody, with accounting (an
 * advance to be released, a reimbursement to be reviewed). A line above the cap of its category is marked, never refused.
 * Only people of a work center with Gastos on can ask, and an open advance blocks another advance when the company says so. The reason and the descriptions never reach the logs.
 */
final readonly class SubmitRequest
{
    public function __construct(
        private CurrentTenant $tenant,
        private CenterAccess $access,
        private PolicyResolver $policies,
        private ApprovalChain $chain,
        private ExpenseNotifier $notifier,
        private AttachReceipt $receipts,
        private ReceiptFiles $files,
    ) {}

    /**
     * A receipt that cannot be kept is refused as AttachReceipt says it, with the index of its line.
     *
     * @throws RequestRefused center_disabled, receipt_missing, spent_on_missing, spent_on_future, category_missing, invoice_unreadable, no_lines, amount_not_positive, category_unavailable, project_unavailable, overrun_reason_missing or open_advance
     */
    public function handle(RequestDraft $draft): ExpenseRequest
    {
        if (! $this->access->enabledFor($draft->employeeId)) {
            throw new RequestRefused('center_disabled');
        }

        $today = CarbonImmutable::now(config()->string('app.display_timezone'))->startOfDay();

        if ($draft->kind === RequestKind::Reimbursement) {
            $this->checkSpent($draft->lines, $today);
        }

        $lines = $this->categorized($draft->lines);
        $this->checkLines($lines);
        $this->checkProject($draft->projectId);
        $amount = array_sum(array_map(fn (LineDraft $line): int => $line->amountCents, $lines));

        $stored = [];

        try {
            $request = DB::transaction(function () use ($draft, $lines, $today, $amount, &$stored): ExpenseRequest {
                return $this->save($draft, $lines, $today, $amount, $stored);
            });
        } catch (Throwable $failure) {
            // The receipts went in inside the transaction: its rollback gave their storage back, the files go now.
            $this->files->delete(...$stored);

            throw $failure;
        }

        Log::info('expenses.request_submitted', [
            'request_id' => $request->id,
            'employee_id' => $request->employee_id,
            'kind' => $request->kind->value,
            'status' => $request->status->value,
            'lines' => count($draft->lines),
            'required_levels' => $request->required_levels,
        ]);
        $this->notifier->moved($request);

        return $request;
    }

    /**
     * @param  list<LineDraft>  $lines  the lines of the draft, each with its category
     * @param  list<string>  $stored  the paths of the receipts kept so far, for the caller to delete on a rollback
     */
    private function save(RequestDraft $draft, array $lines, CarbonImmutable $today, int $amount, array &$stored): ExpenseRequest
    {
        // Held until the end: two advances of the same person never both pass the check of an open one.
        PersonLock::of($draft->employeeId);

        if ($draft->kind === RequestKind::Advance) {
            $this->checkOpenAdvance($draft->employeeId);
        }

        $approver = $this->chain->nextFrom($draft->employeeId, null, $today);
        $terms = $this->policies->for([$draft->employeeId])[$draft->employeeId] ?? new PolicyTerms;
        $spent = $draft->kind === RequestKind::Reimbursement;

        $request = ExpenseRequest::query()->create([
            'tenant_id' => $this->tenant->id(),
            'employee_id' => $draft->employeeId,
            'kind' => $draft->kind,
            'status' => $approver === null ? RequestStatus::withAccounting($draft->kind) : RequestStatus::AwaitingManager,
            'reason' => trim($draft->reason),
            'project_id' => $draft->projectId,
            'starts_on' => $draft->startsOn->toDateString(),
            'ends_on' => $draft->endsOn->toDateString(),
            'amount_cents' => $amount,
            'required_levels' => $this->chain->for($draft->employeeId, $amount)->levels,
            'current_level' => 1,
            'approver_employee_id' => $approver,
            'step_started_on' => $today->toDateString(),
        ]);

        foreach ($lines as $index => $line) {
            $cap = $terms->capFor($line->categoryId);
            $description = trim($line->description ?? '');
            // Past the policy, never without why (C-17); an estimate has no receipt, so only its category's cap counts.
            $overrun = $terms->exceeds($line->categoryId, $line->amountCents, $spent && $line->xml === null, $spent ? ExpenseLine::withoutInvoiceIn($request->id) : 0)
                ? $line->overrunReasonOrRefuse($index)
                : null;

            $saved = ExpenseLine::query()->create([
                'tenant_id' => $request->tenant_id,
                'request_id' => $request->id,
                'phase' => $spent ? LinePhase::Actual : LinePhase::Estimate,
                'category_id' => $line->categoryId,
                'amount_cents' => $line->amountCents,
                'spent_on' => $spent ? $line->spentOn?->toDateString() : null,
                'description' => $spent && $description !== '' ? $description : null,
                'overrun_reason' => $overrun,
                'exceeds_policy' => $cap !== null && $line->amountCents > $cap,
            ]);

            if ($spent) {
                try {
                    $saved = $this->receipts->handle($saved->id, $line->xml, $line->pdf, $line->photo);
                } catch (RequestRefused $refused) {
                    throw new RequestRefused($refused->reason, $index, $refused->getPrevious());
                }

                array_push($stored, ...array_filter([$saved->xml_path, $saved->pdf_path, $saved->photo_path]));
            }
        }

        return $request;
    }

    /**
     * @param  list<LineDraft>  $lines
     */
    private function checkLines(array $lines): void
    {
        if ($lines === []) {
            throw new RequestRefused('no_lines');
        }

        if (array_any($lines, fn (LineDraft $line): bool => $line->amountCents <= 0)) {
            throw new RequestRefused('amount_not_positive');
        }

        $categories = array_values(array_unique(array_map(fn (LineDraft $line): string => $line->categoryId, $lines)));

        if (ExpenseCategory::query()->whereKey($categories)->whereNull('archived_at')->count() !== count($categories)) {
            throw new RequestRefused('category_unavailable');
        }
    }

    /**
     * A line left without its category takes the one its invoice says (CategorySuggestion); without an invoice, or with one
     * of keys the company has no category for, the person has to choose it.
     *
     * @param  list<LineDraft>  $lines
     * @return list<LineDraft>
     */
    private function categorized(array $lines): array
    {
        foreach ($lines as $index => $line) {
            if ($line->categoryId !== '') {
                continue;
            }

            $suggested = $line->xml === null ? null : CategorySuggestion::for($this->invoiceOf($line->xml, $index));

            if ($suggested === null) {
                throw new RequestRefused('category_missing', $index);
            }

            $lines[$index] = $line->withCategory($suggested);
        }

        return $lines;
    }

    private function invoiceOf(string $xml, int $index): CfdiFacts
    {
        try {
            return CfdiReader::read(ReceiptFiles::bytesOf($xml));
        } catch (UnreadableCfdi $unreadable) {
            throw new RequestRefused('invoice_unreadable', $index, $unreadable);
        } catch (RequestRefused $refused) {
            throw new RequestRefused($refused->reason, $index);
        }
    }

    /**
     * What was spent says on which day, never after today in Mexico City, and comes with its receipt, every line of it.
     *
     * @param  list<LineDraft>  $lines
     */
    private function checkSpent(array $lines, CarbonImmutable $today): void
    {
        if (array_any($lines, fn (LineDraft $line): bool => ! $line->hasReceipt())) {
            throw new RequestRefused('receipt_missing');
        }

        if (array_any($lines, fn (LineDraft $line): bool => $line->spentOn === null)) {
            throw new RequestRefused('spent_on_missing');
        }

        foreach ($lines as $index => $line) {
            if ($line->spentOn?->toDateString() > $today->toDateString()) {
                throw new RequestRefused('spent_on_future', $index);
            }
        }
    }

    private function checkProject(?string $projectId): void
    {
        if ($projectId !== null && ! ExpenseProject::query()->whereKey($projectId)->whereNull('archived_at')->exists()) {
            throw new RequestRefused('project_unavailable');
        }
    }

    private function checkOpenAdvance(string $employeeId): void
    {
        $open = ExpenseRequest::query()
            ->where('employee_id', $employeeId)
            ->where('kind', RequestKind::Advance)
            ->whereIn('status', RequestStatus::open())
            ->exists();

        if ($open && ExpenseSetting::forCurrent()->block_open_advances) {
            throw new RequestRefused('open_advance');
        }
    }
}
