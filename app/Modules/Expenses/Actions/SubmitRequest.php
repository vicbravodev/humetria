<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Data\RequestDraft;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\ApprovalChain;
use App\Modules\Expenses\Support\CenterAccess;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A person asks for an advance (diseño §5.1), with its lines estimated. It is born with the first manager of their chain who
 * can take it, with the levels of the company frozen (one more above the threshold); with nobody, with accounting. A line
 * above the cap of its category is marked, never refused. Only people of a work center with Gastos on can ask, and an
 * open advance blocks another when the company says so. The reason never reaches the logs.
 */
final readonly class SubmitRequest
{
    public function __construct(
        private CurrentTenant $tenant,
        private CenterAccess $access,
        private PolicyResolver $policies,
        private ApprovalChain $chain,
        private ExpenseNotifier $notifier,
    ) {}

    /**
     * @throws RequestRefused center_disabled, receipt_missing, no_lines, amount_not_positive, category_unavailable, project_unavailable or open_advance
     */
    public function handle(RequestDraft $draft): ExpenseRequest
    {
        if (! $this->access->enabledFor($draft->employeeId)) {
            throw new RequestRefused('center_disabled');
        }

        // Each line of a reimbursement is what was spent, proven by its receipt; a draft carries none.
        if ($draft->kind === RequestKind::Reimbursement) {
            throw new RequestRefused('receipt_missing');
        }

        $this->checkLines($draft->lines);
        $this->checkProject($draft->projectId);
        $today = CarbonImmutable::now(config()->string('app.display_timezone'))->startOfDay();
        $amount = array_sum(array_map(fn (LineDraft $line): int => $line->amountCents, $draft->lines));

        $request = DB::transaction(function () use ($draft, $today, $amount): ExpenseRequest {
            // Held until the end: two advances of the same person never both pass the check of an open one.
            PersonLock::of($draft->employeeId);
            $this->checkOpenAdvance($draft->employeeId);
            $approver = $this->chain->nextFrom($draft->employeeId, null, $today);
            $terms = $this->policies->for([$draft->employeeId])[$draft->employeeId] ?? new PolicyTerms;

            $request = ExpenseRequest::query()->create([
                'tenant_id' => $this->tenant->id(),
                'employee_id' => $draft->employeeId,
                'kind' => $draft->kind,
                'status' => $approver === null ? RequestStatus::AwaitingAccounting : RequestStatus::AwaitingManager,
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

            foreach ($draft->lines as $line) {
                $cap = $terms->capFor($line->categoryId);

                ExpenseLine::query()->create([
                    'tenant_id' => $request->tenant_id,
                    'request_id' => $request->id,
                    'phase' => LinePhase::Estimate,
                    'category_id' => $line->categoryId,
                    'amount_cents' => $line->amountCents,
                    'exceeds_policy' => $cap !== null && $line->amountCents > $cap,
                ]);
            }

            return $request;
        });

        Log::info('expenses.request_submitted', [
            'request_id' => $request->id,
            'employee_id' => $request->employee_id,
            'kind' => $request->kind->value,
            'status' => $request->status->value,
            'lines' => count($draft->lines),
            'required_levels' => $request->required_levels,
        ]);
        $this->notifier->toApprove($request);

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
            ->whereIn('status', RequestStatus::openAdvance())
            ->exists();

        if ($open && ExpenseSetting::forCurrent()->block_open_advances) {
            throw new RequestRefused('open_advance');
        }
    }
}
