<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Organization\Contracts\Roster;
use App\Support\Mxn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * What «Mis gastos» shows a person in their portal: only what is theirs. Amounts as the form writes them («4200.50»).
 *
 * @phpstan-type Attention array{id: string, kind: 'prove'|'overdue'|'fix'|'return', reason: string, startsOn: string, endsOn: string, released: string|null, proven: string, proofDueOn: string|null, rejected: int, owed: string|null}
 */
final readonly class PortalPages
{
    public const int PER_PAGE = 10; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** The most of what waits on the person that «Mis gastos» puts first. */
    public const int ATTENTION = 5; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private Roster $roster, private PolicyResolver $policies) {}

    /**
     * Their requests, the newest first, how many of their team wait for them, and the categories and projects in use to ask
     * for another.
     *
     * @return array{today: string, teamPending: int, attention: list<Attention>, requests: LengthAwarePaginator<int, array{id: string, kind: string, kindLabel: string, startsOn: string, endsOn: string, reason: string, amount: string, status: string, statusLabel: string}>, categories: list<array{id: string, name: string}>, projects: list<array{id: string, name: string}>, caps: array<string, string>, noInvoice: array{perExpense: string|null, perRequest: string|null, left: string|null}|null}
     */
    public function index(string $employeeId): array
    {
        $requests = ExpenseRequest::withWaitingOnThePerson(ExpenseRequest::query()->where('employee_id', $employeeId))->orderByDesc('created_at')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString();
        $terms = $this->policies->for([$employeeId])[$employeeId] ?? new PolicyTerms;

        return [
            'today' => CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString(),
            'teamPending' => PortalTeamPages::pendingFor($employeeId),
            'attention' => self::attention($employeeId),
            'requests' => $requests->through(fn (ExpenseRequest $request): array => [
                'id' => $request->id,
                'kind' => $request->kind->value,
                'kindLabel' => $request->kind->label(),
                'startsOn' => $request->starts_on->toDateString(),
                'endsOn' => $request->ends_on->toDateString(),
                'reason' => $request->reason,
                'amount' => Mxn::plain($request->amount_cents),
                'status' => $request->status->value,
                'statusLabel' => $request->statusLabel(),
            ]),
            'categories' => self::categories(),
            'projects' => array_values(ExpenseProject::query()->whereNull('archived_at')->orderBy('name')->orderBy('id')->get(['id', 'name'])->map(fn (ExpenseProject $project): array => ['id' => $project->id, 'name' => $project->name])->all()),
            // The caps of the person's policy: to ask why as soon as a line of a new request goes past one (C-17).
            'caps' => self::capsOf($terms),
            'noInvoice' => self::noInvoice($terms, []),
        ];
    }

    /**
     * The most per line of each category, as the form writes amounts.
     *
     * @return array<string, string>
     */
    private static function capsOf(PolicyTerms $terms): array
    {
        return array_map(Mxn::plain(...), $terms->caps());
    }

    /**
     * One request of the person, with its lines and who has it; one that is not theirs does not exist. A line says what
     * proves it (a PDF, a photo), never where its files are. It says what the person may do with it now: prove the advance
     * whose money was given (with the categories to choose and today, the last day what was spent can say), send that
     * proof once it has something and every receipt of it (and how many still wait for theirs) or say nothing was spent
     * before adding anything, and cancel it while it waits or once a receipt was rejected; and what is to be returned. Of
     * an advance given, its balance (AdvanceBalance).
     *
     * @return array{request: array{id: string, kind: string, kindLabel: string, status: string, statusLabel: string, reason: string, project: string|null, startsOn: string, endsOn: string, amount: string, approver: string|null, returned: string|null, released: string|null, proofDueOn: string|null, overdue: bool, askedOn: string, escalationDays: int|null}, lines: list<array{id: string, phase: string, status: string, rejectionReason: string|null, category: string, amount: string, accepted: string|null, exceedsPolicy: bool, spentOn: string|null, description: string|null, overrunReason: string|null, receipts: list<string>, deductible: bool, paidWith: string, sat: string|null, invoiceTotal: string|null, invoice?: array{issuer: string|null, rfc: string, uuid: string, total: string}|null}>, balance: array{released: string, proven: string, left: string, outcome: 'return'|'pay'|'exact'|null, outcomeAmount: string|null, shortfallId: string|null}|null, canAddProof: bool, canSubmitProof: bool, missingReceipts: int, canDeclareNothing: bool, canCancel: bool, today: string, categories: list<array{id: string, name: string}>, noInvoice: array{perExpense: string|null, perRequest: string|null, left: string|null}|null, caps: array<string, string>}
     */
    public function request(string $employeeId, string $requestId): array
    {
        // Whether it waits on the person comes with it: «Vencido» and `overdue` read it without asking again.
        $request = ExpenseRequest::withWaitingOnThePerson(ExpenseRequest::query()->where('employee_id', $employeeId))->findOrFail($requestId);
        $project = $request->project_id === null ? null : ExpenseProject::query()->whereKey($request->project_id)->value('name');
        $lines = self::linesOf([$request->id], withInvoice: true)[$request->id] ?? [];
        $proving = $request->kind === RequestKind::Advance && $request->status === RequestStatus::Released;
        $rejected = $request->status === RequestStatus::InReview && array_any($lines, fn (array $line): bool => $line['status'] === LineStatus::Rejected->value);
        // While proving: the person's policy, to say what it takes without invoice and to ask why past a cap.
        $terms = $proving ? $this->policies->for([$employeeId])[$employeeId] ?? new PolicyTerms : null;
        $spent = array_values(array_filter($lines, fn (array $line): bool => $line['phase'] === LinePhase::Actual->value));
        // What was spent and still waits for its receipt: the proof does not go without it (P14).
        $missing = count(array_filter($spent, fn (array $line): bool => $line['receipts'] === []));

        return [
            'request' => [
                'id' => $request->id,
                'kind' => $request->kind->value,
                'kindLabel' => $request->kind->label(),
                'status' => $request->status->value,
                'statusLabel' => $request->statusLabel(),
                'reason' => $request->reason,
                'project' => is_string($project) ? $project : null,
                'startsOn' => $request->starts_on->toDateString(),
                'endsOn' => $request->ends_on->toDateString(),
                'amount' => Mxn::plain($request->amount_cents),
                'approver' => $request->approver_employee_id === null ? null : $this->roster->find($request->approver_employee_id)?->name,
                'returned' => RequestPages::owed($request),
                // Of an advance given: how much, the day to prove it, and whether it went past that day unresolved.
                'released' => $request->released_cents === null ? null : Mxn::plain($request->released_cents),
                'proofDueOn' => $request->proof_due_on?->toDateString(),
                'overdue' => $request->isOverdue(),
                'askedOn' => $request->created_at->setTimezone(config()->string('app.display_timezone'))->toDateString(),
                // While a manager has it: the business days of the rule in force before the next one steps in.
                'escalationDays' => $request->status === RequestStatus::AwaitingManager ? ExpenseSetting::forCurrent()->escalation_business_days : null,
            ],
            'lines' => $lines,
            // Of an advance given: its money, what was proven of it and what is left, and how it ended.
            'balance' => AdvanceBalance::of($request, $lines),
            'canAddProof' => $proving,
            'canSubmitProof' => $proving && $spent !== [] && $missing === 0,
            'missingReceipts' => $missing,
            // «No gasté nada»: only before anything spent was added to it (DeclareNothingSpent).
            'canDeclareNothing' => $proving && $spent === [],
            'canCancel' => $rejected || in_array($request->status, [RequestStatus::AwaitingManager, RequestStatus::AwaitingAccounting], true),
            'today' => CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString(),
            'categories' => $proving ? self::categories() : [],
            // While proving: the most the person's policy takes without invoice, of each receipt and of the request.
            'noInvoice' => $terms === null ? null : self::noInvoice($terms, $lines),
            'caps' => $terms === null ? [] : self::capsOf($terms),
        ];
    }

    /**
     * The caps without invoice of the person's policy (C-17): of each receipt, of the request, and what is left of the
     * request's counting what it has without invoice still claimed, the company wallet (C-27) and what waits for its receipt
     * aside (never below zero); null without either cap.
     *
     * @param  list<array{phase: string, status: string, amount: string, deductible: bool, paidWith: string, receipts: list<string>}>  $lines
     * @return array{perExpense: string|null, perRequest: string|null, left: string|null}|null
     */
    private static function noInvoice(PolicyTerms $terms, array $lines): ?array
    {
        $perExpense = $terms->noInvoiceCap();
        $perRequest = $terms->noInvoiceRequestCap();

        if ($perExpense === null && $perRequest === null) {
            return null;
        }

        $used = array_sum(array_map(
            fn (array $line): int => $line['phase'] === LinePhase::Actual->value && ! $line['deductible'] && $line['receipts'] !== [] && $line['status'] !== LineStatus::Rejected->value && $line['paidWith'] !== PaidWith::CompanyWallet->value ? Pesos::toCents($line['amount']) ?? 0 : 0,
            $lines,
        ));

        return [
            'perExpense' => $perExpense === null ? null : Mxn::plain($perExpense),
            'perRequest' => $perRequest === null ? null : Mxn::plain($perRequest),
            'left' => $perRequest === null ? null : Mxn::plain(max(0, $perRequest - $used)),
        ];
    }

    /**
     * What waits on the person, in two queries whatever its number, the most urgent first: an advance past its day, one to
     * prove (the nearest day first), receipts accounting rejected to replace or take out, and what was left over of an
     * advance to return. Of each, what was given, what was added to prove it (rejected receipts aside), how many were
     * rejected, and what is owed as accounting closes it (what was given less what was accepted).
     *
     * @return list<Attention>
     */
    private static function attention(string $employeeId): array
    {
        $requests = ExpenseRequest::query()->where('employee_id', $employeeId)
            ->where(fn (Builder $open) => $open
                ->where(fn (Builder $advance) => $advance->where('kind', RequestKind::Advance)->whereIn('status', [RequestStatus::Released, RequestStatus::Approved]))
                ->orWhere(fn (Builder $review) => ExpenseRequest::waitingOnThePerson($review->where('status', RequestStatus::InReview))))
            ->orderByRaw('case when status = ? and overdue_at is not null and overdue_resolution is null then 0 when status = ? then 1 when status = ? then 2 else 3 end', [RequestStatus::Released->value, RequestStatus::Released->value, RequestStatus::InReview->value])
            ->orderBy('proof_due_on')->orderBy('created_at')->orderBy('id')->limit(self::ATTENTION)->get();
        // By request: what was added to prove it (rejected aside), what was accepted of it and how many were rejected; never
        // what the company paid with its card or its wallet, not owed to the person (C-27).
        $sums = [];

        foreach ($requests->isEmpty() ? [] : ExpenseLine::query()->whereIn('request_id', $requests->modelKeys())->where('phase', LinePhase::Actual)->get(['request_id', 'status', 'paid_with', 'amount_cents', 'accepted_cents']) as $line) {
            $sum = $sums[$line->request_id] ?? ['proven' => 0, 'accepted' => 0, 'rejected' => 0];
            $rejected = $line->status === LineStatus::Rejected;
            $own = $line->paid_with === PaidWith::Own;
            $sums[$line->request_id] = [
                'proven' => $sum['proven'] + ($rejected || ! $own ? 0 : $line->amount_cents),
                'accepted' => $sum['accepted'] + ($own && $line->status === LineStatus::Accepted ? $line->recognizedCents() : 0),
                'rejected' => $sum['rejected'] + ($rejected ? 1 : 0),
            ];
        }

        $attention = [];

        foreach ($requests as $request) {
            $sum = $sums[$request->id] ?? ['proven' => 0, 'accepted' => 0, 'rejected' => 0];
            $attention[] = [
                'id' => $request->id,
                'kind' => match ($request->status) {
                    RequestStatus::Released => $request->isOverdue() ? 'overdue' : 'prove',
                    RequestStatus::InReview => 'fix',
                    default => 'return',
                },
                'reason' => $request->reason,
                'startsOn' => $request->starts_on->toDateString(),
                'endsOn' => $request->ends_on->toDateString(),
                'released' => $request->released_cents === null ? null : Mxn::plain($request->released_cents),
                'proven' => Mxn::plain($sum['proven']),
                'proofDueOn' => $request->proof_due_on?->toDateString(),
                'rejected' => $sum['rejected'],
                'owed' => $request->status === RequestStatus::Approved ? Mxn::plain(max(0, ($request->released_cents ?? 0) - $sum['accepted'])) : null,
            ];
        }

        return $attention;
    }

    /**
     * The person's advances being proven (their money given), the nearest day to prove first, in two queries: what was
     * given and what is left of it to prove, counting what was spent with their own money or the advance's and not
     * rejected, with or without its receipt yet (never below zero). Where «Agregar gasto» asks whether it is of one (P11).
     *
     * @return list<array{id: string, reason: string, released: string, left: string, proofDueOn: string|null}>
     */
    public static function openAdvances(string $employeeId): array
    {
        $advances = ExpenseRequest::query()->where('employee_id', $employeeId)->where('kind', RequestKind::Advance)->where('status', RequestStatus::Released)
            ->orderBy('proof_due_on')->orderBy('created_at')->orderBy('id')->get(['id', 'reason', 'released_cents', 'proof_due_on']);
        $spent = [];

        foreach ($advances->isEmpty() ? [] : ExpenseLine::query()->whereIn('request_id', $advances->modelKeys())->where('phase', LinePhase::Actual)->where('paid_with', PaidWith::Own)->where('status', '!=', LineStatus::Rejected)->get(['request_id', 'amount_cents']) as $line) {
            $spent[$line->request_id] = ($spent[$line->request_id] ?? 0) + $line->amount_cents;
        }

        return array_values($advances->map(fn (ExpenseRequest $advance): array => [
            'id' => $advance->id,
            'reason' => $advance->reason,
            'released' => Mxn::plain($advance->released_cents ?? 0),
            'left' => Mxn::plain(max(0, ($advance->released_cents ?? 0) - ($spent[$advance->id] ?? 0))),
            'proofDueOn' => $advance->proof_due_on?->toDateString(),
        ])->all());
    }

    /** Whether the person has a request not resolved yet: one to see through after their center switched Gastos off. */
    public static function hasOpen(string $employeeId): bool
    {
        return ExpenseRequest::query()->where('employee_id', $employeeId)->whereIn('status', RequestStatus::open())->exists();
    }

    /**
     * The categories in use, to pick one.
     *
     * @return list<array{id: string, name: string}>
     */
    private static function categories(): array
    {
        return array_values(ExpenseCategory::query()->whereNull('archived_at')->orderBy('name')->orderBy('id')->get(['id', 'name'])->map(fn (ExpenseCategory $category): array => ['id' => $category->id, 'name' => $category->name])->all());
    }

    /**
     * The lines of these requests, in two queries whatever their number, by request: estimated or spent, what accounting
     * said of it (and why it rejected it). A line says what proves it (a PDF, a photo), never where its files are, and, for
     * every reader, what the SAT said of its invoice and the invoice's total when the line claims only part of it
     * (criterio C-09); for the person, also what was read of the invoice (`withInvoice`).
     *
     * @param  list<string>  $requestIds
     * @return array<string, list<array{id: string, phase: string, status: string, rejectionReason: string|null, category: string, amount: string, accepted: string|null, exceedsPolicy: bool, spentOn: string|null, description: string|null, overrunReason: string|null, receipts: list<string>, deductible: bool, paidWith: string, sat: string|null, invoiceTotal: string|null, invoice?: array{issuer: string|null, rfc: string, uuid: string, total: string}|null}>>
     */
    public static function linesOf(array $requestIds, bool $withInvoice = false): array
    {
        $lines = ExpenseLine::query()->whereIn('request_id', $requestIds)->orderBy('created_at')->orderBy('id')->get();
        $categories = ExpenseCategory::query()->whereKey($lines->pluck('category_id')->unique()->values())->get(['id', 'name'])->mapWithKeys(fn (ExpenseCategory $category): array => [$category->id => $category->name]);
        $rows = [];

        foreach ($lines as $line) {
            $rows[$line->request_id][] = [
                'id' => $line->id,
                'phase' => $line->phase->value,
                'status' => $line->status->value,
                'rejectionReason' => $line->rejection_reason,
                'category' => $categories->get($line->category_id, ''),
                'amount' => Mxn::plain($line->amount_cents),
                // Accepted up to its cap: what was recognized of it, the rest the person's.
                'accepted' => $line->accepted_cents === null ? null : Mxn::plain($line->accepted_cents),
                'exceedsPolicy' => $line->exceeds_policy,
                'spentOn' => $line->spent_on?->toDateString(),
                'description' => $line->description,
                // Why it went past the policy, in the person's words.
                'overrunReason' => $line->overrun_reason,
                'receipts' => array_values(array_filter([$line->xml_path === null ? null : 'xml', $line->pdf_path === null ? null : 'pdf', $line->photo_path === null ? null : 'photo'])),
                'deductible' => $line->deductible,
                'paidWith' => $line->paid_with->value,
                'sat' => $line->sat_status?->value,
                'invoiceTotal' => $line->cfdi_total_cents !== null && $line->amount_cents < $line->cfdi_total_cents ? Mxn::plain($line->cfdi_total_cents) : null,
                ...($withInvoice ? ['invoice' => self::invoiceOf($line)] : []),
            ];
        }

        return $rows;
    }

    /**
     * What was read of the invoice of a line, for the person: who issued it, its RFC, its folio fiscal and its total.
     *
     * @return array{issuer: string|null, rfc: string, uuid: string, total: string}|null
     */
    private static function invoiceOf(ExpenseLine $line): ?array
    {
        if ($line->cfdi_uuid === null || $line->issuer_rfc === null || $line->cfdi_total_cents === null) {
            return null;
        }

        return ['issuer' => $line->issuer_name, 'rfc' => $line->issuer_rfc, 'uuid' => mb_strtoupper($line->cfdi_uuid), 'total' => Mxn::plain($line->cfdi_total_cents)];
    }
}
