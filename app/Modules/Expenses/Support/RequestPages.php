<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\ReversalKind;
use App\Modules\Expenses\Enums\SettledBy;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseReversal;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterQuery;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Support\Mxn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * The panel's requests of Gastos: what waits for accounting first (to release, to review, to pay), the advances overdue and
 * every request, each tab with how many it holds, found by the name of who asked; and one request opened, with what each
 * step decided, its lines, what the SAT said of each invoice and, for accounting, its taxes and notices.
 *
 * @phpstan-import-type Taxes from ReviewTaxes
 *
 * @phpstan-type PanelLine array{id: string, phase: string, status: string, rejectionReason: string|null, category: string, amount: string, accepted: string|null, exceedsPolicy: bool, spentOn: string|null, description: string|null, overrunReason: string|null, receipts: list<string>, deductible: bool, paidWith: string, sat: string|null, invoiceTotal: string|null, invoice?: array{issuer: string|null, rfc: string, uuid: string, total: string}|null, cap: string|null, upToCap: string|null, noInvoiceRequest: array{cap: string, total: string}|null, satCheckedAt: string|null, taxes: Taxes|null, undo: array{until: string|null}|null}
 * @phpstan-type Reversal array{id: string, kind: string, what: string, who: string, decidedOn: string, undoneAt: string, reason: string}
 * @phpstan-type Balance array{base: string, accepted: string, pending: string, rest: string, short: bool, company: string|null, reviewed: int, count: int}
 * @phpstan-type Row array{id: string, name: string, kindLabel: string, amount: string, status: string, statusLabel: string, startsOn: string, endsOn: string, askedOn: string, proofDueOn: string|null, toPay: string|null}
 */
final readonly class RequestPages
{
    public const int PER_PAGE = 15; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** The tabs, the one accounting opens on first; «open» holds what is not closed yet (C-22), wherever it is. */
    public const array TABS = ['release', 'review', 'pay', 'overdue', 'open', 'all']; // @pest-mutate-ignore: RemoveArrayItem

    public function __construct(private Roster $roster, private Members $members, private AccountingStep $step, private WorkCenters $workCenters, private PolicyResolver $policies, private CenterRequests $centerRequests) {}

    /**
     * Narrowed by the name of who asked and by a work center of the company (one that is not is left out).
     *
     * @return array{tab: string, q: string, center: array{value: string, label: string}|null, counts: array{open: int, release: int, review: int, pay: int, overdue: int, all: int}, requests: LengthAwarePaginator<int, Row>}
     */
    public function index(string $tab, string $search, string $centerId = ''): array
    {
        $tab = in_array($tab, self::TABS, true) ? $tab : self::TABS[0];
        $people = $search === '' ? null : $this->roster->matchingIds(new RosterQuery(search: $search));
        $center = Str::isUuid($centerId) ? $this->workCenters->profile($centerId) : null;

        if ($center !== null) {
            $inCenter = $this->centerRequests->askersIn($center->id);
            $people = $people === null ? $inCenter : array_values(array_intersect($people, $inCenter));
        }

        $page = self::withLeft(ExpenseRequest::withWaitingOnThePerson(self::inTab(self::among($people), $tab)))->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();
        $names = $this->roster->findMany(array_values(array_unique(array_map(fn (ExpenseRequest $request): string => $request->employee_id, $page->items()))));

        return [
            'tab' => $tab,
            'q' => $search,
            'center' => $center === null ? null : ['value' => $center->id, 'label' => $center->name],
            'counts' => self::counts($people),
            'requests' => $page->through(fn (ExpenseRequest $request): array => [
                'id' => $request->id,
                'name' => ($names[$request->employee_id] ?? null)->name ?? '',
                'kindLabel' => $request->kind->label(),
                'amount' => Mxn::plain($request->amount_cents),
                'status' => $request->status->value,
                'statusLabel' => $request->statusLabel(),
                'startsOn' => $request->starts_on->toDateString(),
                'endsOn' => $request->ends_on->toDateString(),
                'askedOn' => $request->created_at->setTimezone(config()->string('app.display_timezone'))->toDateString(),
                'proofDueOn' => $request->proof_due_on?->toDateString(),
                'toPay' => self::payable($request) ? Mxn::plain($request->amount_cents - (is_int($left = $request->getAttribute('left_cents')) ? $left : 0)) : null,
            ]),
        ];
    }

    /** A reimbursement approved, to be paid: what is paid of it is what was accepted (ProofClosing::toPay). */
    private static function payable(ExpenseRequest $request): bool
    {
        return $request->kind === RequestKind::Reimbursement && $request->status === RequestStatus::Approved;
    }

    /**
     * Reads with each request of a page what was left to the person of its receipts accepted up to their cap, as
     * ProofClosing::toPay counts it, so a row says what is paid without one query per row.
     *
     * @param  Builder<ExpenseRequest>  $requests
     * @return Builder<ExpenseRequest>
     */
    private static function withLeft(Builder $requests): Builder
    {
        $left = $requests->getQuery()->newQuery()->from('expense_lines')
            ->selectRaw('coalesce(sum(amount_cents - '.ExpenseLine::RECOGNIZED.'), 0)::bigint')
            ->whereColumn('expense_lines.request_id', 'expense_requests.id')
            ->whereColumn('expense_lines.tenant_id', 'expense_requests.tenant_id')
            ->whereNotNull('expense_lines.accepted_cents');

        return $requests->selectSub($left, 'left_cents');
    }

    /**
     * One request of the company, with each step it went through, its lines, and whether whoever looks may decide it now:
     * someone of accounting or the owner, while it waits to be released, its receipts while they are in review, or its
     * payment (a reimbursement) or the return of what was left over (an advance) once approved, or how an advance overdue
     * was resolved; never who asked for it. An
     * advance given says what was proven of it, what is owed, and once settled what was returned or the reimbursement of
     * what was missing.
     *
     * Accounting, never on what it may have asked for (not even the owner alone), also reads what can still be undone of
     * its decisions and until when, and the history of what was undone, with its reason (C-29). Anyone else reads none of
     * it, and an approval undone is left out of the steps: it is internal to accounting.
     *
     * @return array{request: array{id: string, name: string, kind: string, kindLabel: string, status: string, statusLabel: string, reason: string, project: string|null, startsOn: string, endsOn: string, askedOn: string, amount: string, released: string|null, releasedOn: string|null, proofDueOn: string|null, approver: string|null, level: int, levels: int, proven: string|null, owed: string|null, returned: string|null, overdue: bool, settledOn: string|null, shortfall: array{id: string, amount: string, status: string, statusLabel: string, approver: string|null, level: int, levels: int, createdOn: string, stepStartedOn: string, settledOn: string|null, escalationDays: int|null}|null, parentId: string|null, overdueResolution: string|null, toPay: string|null, center: string|null, area: string|null}, approvals: list<array{id: string, step: string, who: string, decision: string, decisionLabel: string, decidedOn: string, reason: string|null, undone: bool}>, lines: list<PanelLine>, balance: Balance|null, today: string, canDecide: bool, canReview: bool, canConfirmReturn: bool, canPay: bool, canResolveOverdue: bool, undo: array{kind: string, until: string|null}|null, reversals: list<Reversal>, ownRequest: bool, unlinked: bool}
     */
    public function show(string $requestId, int $userId, bool $approves): array
    {
        $request = ExpenseRequest::query()->findOrFail($requestId);
        $project = $request->project_id === null ? null : ExpenseProject::query()->whereKey($request->project_id)->value('name');
        $approvals = ExpenseApproval::query()->where('request_id', $request->id)->orderBy('decided_at')->orderBy('id')->get();
        // What was missing of a settled advance, asked for as a reimbursement of its own: where it goes now, and who has it.
        $shortfall = $request->status === RequestStatus::Settled && $request->kind === RequestKind::Advance
            ? ExpenseRequest::query()->where('parent_request_id', $request->id)->first(['id', 'kind', 'status', 'amount_cents', 'approver_employee_id', 'current_level', 'required_levels', 'step_started_on', 'created_at', 'settled_at'])
            : null;
        $people = $this->roster->findMany(array_values(array_unique(array_filter([$request->employee_id, $request->approver_employee_id, $shortfall?->approver_employee_id, ...$approvals->pluck('approver_employee_id')->all()], is_string(...)))));
        // Read once: whom the roster cannot tell apart may have asked for it, and decides nothing (money A4).
        $ownIds = $this->step->ownIds($userId);
        $unlinked = $ownIds === [];
        $own = $unlinked || in_array($request->employee_id, $ownIds, true);
        // Whoever asked never decides it, save the owner with nobody else approving as accounting (final ruling #6).
        $ownerAlone = $own && $approves && $this->step->ownerAlone($userId);
        $decides = $approves && (! $own || $ownerAlone);
        $waits = $request->status === RequestStatus::AwaitingAccounting && $request->kind === RequestKind::Advance;
        $person = $people[$request->employee_id] ?? null;
        $timezone = config()->string('app.display_timezone');
        $actual = ExpenseLine::query()->where('request_id', $request->id)->where('phase', LinePhase::Actual)->get();
        $overdue = $request->isOverdue();
        // Undoing is accounting's, never on what it may have asked for, not even the owner alone (C-29).
        $undoes = $approves && ! $own;
        $reversals = ExpenseReversal::query()->where('request_id', $request->id)->orderBy('undone_at')->orderBy('id')->get();
        $undone = $reversals->map(fn (ExpenseReversal $reversal): ?string => $reversal->approval_id)->filter()->values()->all();
        $approvals = $approvals->reject(fn (ExpenseApproval $approval): bool => ! $undoes && in_array($approval->id, $undone, true))->values();
        $days = $undoes ? ExpenseSetting::forCurrent()->undo_days : null;
        $lines = $this->reviewed($request, $actual, PortalPages::linesOf([$request->id], withInvoice: true)[$request->id] ?? [], $undoes && in_array($request->status, [RequestStatus::InReview, RequestStatus::Approved, RequestStatus::Settled], true) && UndoStep::closed($request) === null, $days);

        return [
            'request' => [
                'id' => $request->id,
                'name' => ($people[$request->employee_id] ?? null)->name ?? '',
                'kind' => $request->kind->value,
                'kindLabel' => $request->kind->label(),
                'status' => $request->status->value,
                'statusLabel' => $overdue ? 'Vencido' : $request->status->labelFor($request->kind),
                'overdue' => $overdue,
                'reason' => $request->reason,
                'project' => is_string($project) ? $project : null,
                'startsOn' => $request->starts_on->toDateString(),
                'endsOn' => $request->ends_on->toDateString(),
                'askedOn' => $request->created_at->setTimezone(config()->string('app.display_timezone'))->toDateString(),
                'amount' => Mxn::plain($request->amount_cents),
                'released' => $request->released_cents === null ? null : Mxn::plain($request->released_cents),
                'releasedOn' => $request->released_at?->setTimezone($timezone)->toDateString(),
                'proofDueOn' => $request->proof_due_on?->toDateString(),
                'approver' => $request->approver_employee_id === null ? null : ($people[$request->approver_employee_id] ?? null)?->name,
                'level' => $request->current_level,
                'levels' => $request->required_levels,
                'proven' => $request->released_cents === null ? null : Mxn::plain(ProofClosing::proven($request->id)),
                'owed' => self::owed($request),
                'returned' => $request->status !== RequestStatus::Settled || $request->returned_cents === null ? null : Mxn::plain($request->returned_cents),
                'settledOn' => $request->settled_at?->setTimezone($timezone)->toDateString(),
                'shortfall' => $shortfall === null ? null : [
                    'id' => $shortfall->id,
                    'amount' => Mxn::plain($shortfall->amount_cents),
                    'status' => $shortfall->status->value,
                    'statusLabel' => $shortfall->status->labelFor($shortfall->kind),
                    'approver' => $shortfall->approver_employee_id === null ? null : ($people[$shortfall->approver_employee_id] ?? null)?->name,
                    'level' => $shortfall->current_level,
                    'levels' => $shortfall->required_levels,
                    'createdOn' => $shortfall->created_at->setTimezone($timezone)->toDateString(),
                    'stepStartedOn' => $shortfall->step_started_on->toDateString(),
                    'settledOn' => $shortfall->settled_at?->setTimezone($timezone)->toDateString(),
                    // While a manager has it: the business days of the rule in force before the next one steps in.
                    'escalationDays' => $shortfall->status === RequestStatus::AwaitingManager ? ExpenseSetting::forCurrent()->escalation_business_days : null,
                ],
                'parentId' => $request->parent_request_id,
                'overdueResolution' => $request->overdue_resolution?->label(),
                // What is paid of a reimbursement to be paid: what was accepted of it, never what it asked for.
                'toPay' => self::payable($request) ? Mxn::plain(ProofClosing::toPay($request)) : null,
                'center' => $person === null ? null : $this->workCenters->profile($person->workCenterId)?->name,
                'area' => $person?->areaName,
            ],
            'approvals' => array_values($approvals->map(fn (ExpenseApproval $approval): array => [
                'id' => $approval->id,
                'step' => $approval->level === null ? 'Contabilidad' : "Nivel {$approval->level}",
                // Accounting's: the member by id (the company's members are read once, for whether whoever looks asked for it).
                'who' => $approval->approver_employee_id === null ? $this->members->find($approval->decided_by_user_id ?? 0)->name ?? '' : ($people[$approval->approver_employee_id] ?? null)->name ?? '',
                'decision' => $approval->decision->value,
                'decisionLabel' => $approval->decision->label(),
                'decidedOn' => $approval->decided_at->setTimezone(config()->string('app.display_timezone'))->toDateString(),
                'reason' => $approval->reason,
                'undone' => in_array($approval->id, $undone, true),
            ])->all()),
            'lines' => $lines,
            'balance' => self::balance($request, $actual),
            'today' => CarbonImmutable::now($timezone)->toDateString(),
            'canDecide' => $decides && $waits,
            'canReview' => $decides && $request->status === RequestStatus::InReview,
            'canConfirmReturn' => $decides && $request->status === RequestStatus::Approved && $request->kind === RequestKind::Advance,
            'canPay' => $decides && $request->status === RequestStatus::Approved && $request->kind === RequestKind::Reimbursement,
            'canResolveOverdue' => $decides && $request->isOverdue(),
            'undo' => $undoes ? $this->undoOf($request, $approvals, $actual, $undone, $days) : null,
            'reversals' => $undoes ? $this->history($reversals, $lines) : [],
            // «Someone else decides it» is true but of the owner alone, who decides it themself; of whom the roster cannot tell
            // apart it is unknown, and the page says why instead (money A4).
            'ownRequest' => $own && ! $ownerAlone && ! $unlinked,
            'unlinked' => $unlinked && $approves && ! $ownerAlone,
        ];
    }

    /**
     * What accounting needs of each receipt to review it: the cap of the person's policy it is held to, what it may be
     * accepted for when it is over that cap and the policy allows it (the same AcceptUpToCap takes), and when the SAT
     * answered for its invoice; and, to whoever may undo, until when its review can still be undone (C-29).
     *
     * @param  Collection<int, ExpenseLine>  $actual
     * @param  list<array{id: string, phase: string, status: string, rejectionReason: string|null, category: string, amount: string, accepted: string|null, exceedsPolicy: bool, spentOn: string|null, description: string|null, overrunReason: string|null, receipts: list<string>, deductible: bool, paidWith: string, sat: string|null, invoiceTotal: string|null, invoice?: array{issuer: string|null, rfc: string, uuid: string, total: string}|null}>  $lines
     * @return list<PanelLine>
     */
    private function reviewed(ExpenseRequest $request, Collection $actual, array $lines, bool $undoable, ?int $days): array
    {
        $terms = $actual->isEmpty() ? new PolicyTerms : $this->policies->for([$request->employee_id])[$request->employee_id] ?? new PolicyTerms;
        $byId = $actual->keyBy('id');
        // What the request adds up without invoice still claimed, against its cap per request (C-17); never the wallet (C-27).
        $requestCap = $terms->noInvoiceRequestCap();
        $withoutInvoice = $actual->filter(fn (ExpenseLine $line): bool => self::heldWithoutInvoice($line) && $line->voided_at === null && $line->status !== LineStatus::Rejected)
            ->sum(fn (ExpenseLine $line): int => $line->amount_cents);

        // The company's rule of the caps of the LISR is read only when an invoice of the request has something to say (C-25).
        $isrCaps = $actual->contains(fn (ExpenseLine $line): bool => $line->cfdi !== null) && ExpenseSetting::forCurrent()->isr_cap_warnings;
        $daily = InvoiceWarnings::daily($actual, $isrCaps);

        return array_map(function (array $row) use ($byId, $terms, $requestCap, $withoutInvoice, $isrCaps, $daily, $undoable, $days): array {
            $line = $byId->get($row['id']);
            $cap = $line === null ? null : $terms->capOf($line->category_id, $line->cfdi_uuid !== null);
            $upTo = $line === null || $line->status !== LineStatus::Pending ? null : $terms->upToCap($line->category_id, $line->cfdi_uuid !== null, $line->amount_cents);

            return [
                ...$row,
                'cap' => $cap === null ? null : Mxn::plain($cap),
                'upToCap' => $upTo === null ? null : Mxn::plain($upTo),
                'noInvoiceRequest' => $requestCap === null || $line === null || ! self::heldWithoutInvoice($line) ? null : ['cap' => Mxn::plain($requestCap), 'total' => Mxn::plain($withoutInvoice)],
                'satCheckedAt' => $line?->sat_checked_at?->setTimezone(config()->string('app.display_timezone'))->toIso8601String(),
                'taxes' => $line === null ? null : ReviewTaxes::of($line, $daily[$line->id] ?? [], $isrCaps),
                'undo' => $undoable && $line?->reviewed_at !== null && $line->status !== LineStatus::Pending ? self::window($line->reviewed_at, $days) : null,
            ];
        }, $lines);
    }

    /**
     * What accounting can still undo of the request as a whole, and until when (C-29): a payment or a confirmed return, the
     * release of an advance nobody started proving and not overdue, or its rejection of an advance, unless the rule of the
     * company blocks a second open advance and the person has one. The actions check it again.
     *
     * @param  Collection<int, ExpenseApproval>  $approvals
     * @param  Collection<int, ExpenseLine>  $actual
     * @param  array<int, string>  $undone
     * @return array{kind: string, until: string|null}|null
     */
    private function undoOf(ExpenseRequest $request, Collection $approvals, Collection $actual, array $undone, ?int $days): ?array
    {
        $last = fn (ApprovalDecision $decision): ?CarbonImmutable => $approvals
            ->filter(fn (ExpenseApproval $approval): bool => $approval->level === null && $approval->decision === $decision && ! in_array($approval->id, $undone, true))
            ->last()?->decided_at;

        [$kind, $decidedAt] = match (true) {
            $request->settled_by === SettledBy::Paid => [ReversalKind::Payment, $request->settled_at],
            $request->settled_by === SettledBy::Returned => [ReversalKind::Return, $request->settled_at],
            $request->status === RequestStatus::Released && $request->overdue_at === null && $actual->isEmpty() => [ReversalKind::Release, $last(ApprovalDecision::Approved)],
            $request->status === RequestStatus::Rejected && ! OpenAdvances::block($request->employee_id) => [ReversalKind::Rejection, $last(ApprovalDecision::Rejected)],
            default => [null, null],
        };

        $window = $decidedAt === null ? null : self::window($decidedAt, $days);

        return $kind === null || $window === null ? null : ['kind' => $kind->value, ...$window];
    }

    /**
     * Until which day of Mexico City a decision taken at `$decidedAt` can be undone (null: no limit), or null once it no
     * longer can.
     *
     * @return array{until: string|null}|null
     */
    private static function window(CarbonImmutable $decidedAt, ?int $days): ?array
    {
        return UndoWindow::open($decidedAt, $days) ? ['until' => UndoWindow::until($decidedAt, $days)?->toDateString()] : null;
    }

    /**
     * What accounting undid of the request, oldest first: what, who and when, and why.
     *
     * @param  Collection<int, ExpenseReversal>  $reversals
     * @param  list<PanelLine>  $lines
     * @return list<Reversal>
     */
    private function history(Collection $reversals, array $lines): array
    {
        $categories = array_column($lines, 'category', 'id');
        $timezone = config()->string('app.display_timezone');

        return array_values($reversals->map(fn (ExpenseReversal $reversal): array => [
            'id' => $reversal->id,
            'kind' => $reversal->kind->value,
            'what' => match ($reversal->kind) {
                ReversalKind::Receipt => ($reversal->line_status === LineStatus::Rejected ? 'Rechazo' : 'Aceptación').' del comprobante de '.($reversal->line_id === null ? 'un gasto' : $categories[$reversal->line_id] ?? 'un gasto'),
                ReversalKind::Payment => 'Pago del reembolso',
                ReversalKind::Return => 'Devolución confirmada',
                ReversalKind::Release => 'Entrega del anticipo',
                ReversalKind::Rejection => 'Rechazo del anticipo',
            },
            'who' => $this->members->find($reversal->undone_by_user_id)->name ?? '',
            'decidedOn' => $reversal->decided_at->setTimezone($timezone)->toDateString(),
            'undoneAt' => $reversal->undone_at->setTimezone($timezone)->toIso8601String(),
            'reason' => $reversal->reason,
        ])->all());
    }

    /** A receipt held to the caps without invoice (C-17): one without invoice, never what the company wallet paid (C-27). */
    private static function heldWithoutInvoice(ExpenseLine $line): bool
    {
        return $line->cfdi_uuid === null && $line->paid_with !== PaidWith::CompanyWallet;
    }

    /**
     * How what was spent stands against what was given of an advance (or asked of a reimbursement): accepted (each for what
     * was recognized of it), still to review, and what would be left over (or missing, `short`), of what the person paid;
     * apart, what the company paid (C-27, null without any); how many were reviewed.
     * Null without anything spent.
     *
     * @param  Collection<int, ExpenseLine>  $actual
     * @return Balance|null
     */
    private static function balance(ExpenseRequest $request, Collection $actual): ?array
    {
        if ($actual->isEmpty()) {
            return null;
        }

        $base = $request->released_cents ?? $request->amount_cents;
        $own = $actual->where('paid_with', PaidWith::Own);
        $accepted = $own->where('status', LineStatus::Accepted)->sum(fn (ExpenseLine $line): int => $line->recognizedCents());
        $pending = $own->where('status', LineStatus::Pending)->sum(fn (ExpenseLine $line): int => $line->amount_cents);
        $rest = $base - $accepted - $pending;
        // What the company paid with its card or its wallet, rejected aside: never set against what was given (C-27).
        $company = $actual->where('paid_with', '!=', PaidWith::Own)->where('status', '!=', LineStatus::Rejected)->sum(fn (ExpenseLine $line): int => $line->amount_cents);

        return [
            'base' => Mxn::plain($base),
            'accepted' => Mxn::plain($accepted),
            'pending' => Mxn::plain($pending),
            'rest' => Mxn::plain(abs($rest)),
            'short' => $rest < 0,
            'company' => $company === 0 ? null : Mxn::plain($company),
            'reviewed' => $actual->where('status', '<>', LineStatus::Pending)->count(),
            'count' => $actual->count(),
        ];
    }

    /**
     * What the person is to return of an advance: what was left over while it waits for its return, or what was not proven
     * of one cancelled after its money was given.
     */
    public static function owed(ExpenseRequest $request): ?string
    {
        $cents = match (true) { // @pest-mutate-ignore: TrueToFalse
            $request->kind !== RequestKind::Advance => null,
            $request->status === RequestStatus::Approved => ProofClosing::owed($request),
            $request->status === RequestStatus::Cancelled => $request->returned_cents,
            default => null,
        };

        return $cents === null ? null : Mxn::plain($cents);
    }

    /**
     * @param  list<string>|null  $people  null for everybody
     * @return Builder<ExpenseRequest>
     */
    private static function among(?array $people): Builder
    {
        return ExpenseRequest::query()->when($people !== null, fn (Builder $requests) => $requests->among('employee_id', $people ?? []));
    }

    /**
     * @param  Builder<ExpenseRequest>  $requests
     * @return Builder<ExpenseRequest>
     */
    private static function inTab(Builder $requests, string $tab): Builder
    {
        return match ($tab) {
            'release' => $requests->where('status', RequestStatus::AwaitingAccounting)->orderBy('created_at'),
            'review' => $requests->where('status', RequestStatus::InReview)->orderBy('created_at'),
            'pay' => $requests->where('status', RequestStatus::Approved)->orderBy('created_at'),
            'overdue' => self::overdue($requests)->orderBy('proof_due_on'),
            'open' => $requests->whereIn('status', RequestStatus::open())->orderByDesc('created_at'),
            default => $requests->orderByDesc('created_at'),
        };
    }

    /**
     * An advance whose term ran out without its proof, still not sent or waiting on the person (a receipt rejected, none left
     * to review), and what was done about it not recorded yet (diseño §5.6). One whose proof came late is in review.
     *
     * @param  Builder<ExpenseRequest>  $requests
     * @return Builder<ExpenseRequest>
     */
    private static function overdue(Builder $requests): Builder
    {
        return ExpenseRequest::whereOverdue($requests);
    }

    /**
     * @param  list<string>|null  $people
     * @return array{open: int, release: int, review: int, pay: int, overdue: int, all: int}
     */
    private static function counts(?array $people): array
    {
        $byStatus = self::among($people)->toBase()->select('status')->selectRaw('count(*) as total')->groupBy('status')->orderBy('status')->pluck('total', 'status');
        $of = fn (RequestStatus $status): int => is_int($total = $byStatus->get($status->value)) ? $total : 0;

        return [
            'open' => array_sum(array_map($of, RequestStatus::open())),
            'release' => $of(RequestStatus::AwaitingAccounting),
            'review' => $of(RequestStatus::InReview),
            'pay' => $of(RequestStatus::Approved),
            'overdue' => self::overdue(self::among($people))->count(),
            'all' => array_sum(array_map(fn (mixed $total): int => is_int($total) ? $total : 0, $byStatus->all())),
        ];
    }
}
