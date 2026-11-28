<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterQuery;
use App\Modules\Tenancy\Contracts\Members;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The panel's requests of Gastos: what waits for accounting first (to release, to review, to pay), the advances overdue and
 * every request, each tab with how many it holds, found by the name of who asked; and one request opened, with what each
 * step decided, its lines and what the SAT said of each invoice.
 *
 * @phpstan-type Row array{id: string, name: string, kindLabel: string, amount: string, status: string, statusLabel: string, startsOn: string, endsOn: string, askedOn: string, proofDueOn: string|null}
 */
final readonly class RequestPages
{
    public const int PER_PAGE = 15;

    /** The tabs, the one accounting opens on first. */
    public const array TABS = ['release', 'review', 'pay', 'overdue', 'all'];

    public function __construct(private Roster $roster, private Members $members, private AccountingStep $step) {}

    /**
     * @return array{tab: string, q: string, counts: array{release: int, review: int, pay: int, overdue: int, all: int}, requests: LengthAwarePaginator<int, Row>}
     */
    public function index(string $tab, string $search): array
    {
        $tab = in_array($tab, self::TABS, true) ? $tab : self::TABS[0];
        $people = $search === '' ? null : $this->roster->matchingIds(new RosterQuery(search: $search));
        $page = ExpenseRequest::withWaitingOnThePerson(self::inTab(self::among($people), $tab))->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();
        $names = $this->roster->findMany(array_values(array_unique(array_map(fn (ExpenseRequest $request): string => $request->employee_id, $page->items()))));

        return [
            'tab' => $tab,
            'q' => $search,
            'counts' => self::counts($people),
            'requests' => $page->through(fn (ExpenseRequest $request): array => [
                'id' => $request->id,
                'name' => ($names[$request->employee_id] ?? null)->name ?? '',
                'kindLabel' => $request->kind->label(),
                'amount' => Pesos::fromCents($request->amount_cents),
                'status' => $request->status->value,
                'statusLabel' => $request->statusLabel(),
                'startsOn' => $request->starts_on->toDateString(),
                'endsOn' => $request->ends_on->toDateString(),
                'askedOn' => $request->created_at->setTimezone(config()->string('app.display_timezone'))->toDateString(),
                'proofDueOn' => $request->proof_due_on?->toDateString(),
            ]),
        ];
    }

    /**
     * One request of the company, with each step it went through, its lines, and whether whoever looks may decide it now:
     * someone of accounting or the owner, while it waits to be released, its receipts while they are in review, or its
     * payment (a reimbursement) or the return of what was left over (an advance) once approved, or how an advance overdue
     * was resolved; never who asked for it. An
     * advance given says what was proven of it, what is owed, and once settled what was returned or the reimbursement of
     * what was missing.
     *
     * @return array{request: array{id: string, name: string, kind: string, kindLabel: string, status: string, statusLabel: string, reason: string, project: string|null, startsOn: string, endsOn: string, askedOn: string, amount: string, released: string|null, proofDueOn: string|null, approver: string|null, level: int, levels: int, proven: string|null, owed: string|null, returned: string|null, shortfall: array{id: string, amount: string}|null, parentId: string|null, overdueResolution: string|null}, approvals: list<array{id: string, step: string, who: string, decision: string, decisionLabel: string, decidedOn: string, reason: string|null}>, lines: list<array{id: string, category: string, amount: string, exceedsPolicy: bool, spentOn: string|null, description: string|null, receipts: list<string>, deductible: bool, sat: string|null, invoiceTotal: string|null, invoice?: array{issuer: string|null, rfc: string, uuid: string, total: string}|null}>, canDecide: bool, canReview: bool, canConfirmReturn: bool, canPay: bool, canResolveOverdue: bool, ownRequest: bool}
     */
    public function show(string $requestId, int $userId, bool $approves): array
    {
        $request = ExpenseRequest::query()->findOrFail($requestId);
        $project = $request->project_id === null ? null : ExpenseProject::query()->whereKey($request->project_id)->value('name');
        $approvals = ExpenseApproval::query()->where('request_id', $request->id)->orderBy('decided_at')->orderBy('id')->get();
        $people = $this->roster->findMany(array_values(array_unique(array_filter([$request->employee_id, $request->approver_employee_id, ...$approvals->pluck('approver_employee_id')->all()], is_string(...)))));
        $own = $this->step->askedBy($userId, $request->employee_id);
        // Whoever asked never decides it, save the owner with nobody else approving as accounting (final ruling #6).
        $ownerAlone = $own && $approves && $this->step->mayDecide($userId, $request->employee_id);
        $decides = $approves && (! $own || $ownerAlone);
        $waits = $request->status === RequestStatus::AwaitingAccounting && $request->kind === RequestKind::Advance;
        // What was missing of a settled advance, asked for as a reimbursement of its own.
        $shortfall = $request->status === RequestStatus::Settled && $request->kind === RequestKind::Advance
            ? ExpenseRequest::query()->where('parent_request_id', $request->id)->first(['id', 'amount_cents'])
            : null;

        return [
            'request' => [
                'id' => $request->id,
                'name' => ($people[$request->employee_id] ?? null)->name ?? '',
                'kind' => $request->kind->value,
                'kindLabel' => $request->kind->label(),
                'status' => $request->status->value,
                'statusLabel' => $request->statusLabel(),
                'reason' => $request->reason,
                'project' => is_string($project) ? $project : null,
                'startsOn' => $request->starts_on->toDateString(),
                'endsOn' => $request->ends_on->toDateString(),
                'askedOn' => $request->created_at->setTimezone(config()->string('app.display_timezone'))->toDateString(),
                'amount' => Pesos::fromCents($request->amount_cents),
                'released' => $request->released_cents === null ? null : Pesos::fromCents($request->released_cents),
                'proofDueOn' => $request->proof_due_on?->toDateString(),
                'approver' => $request->approver_employee_id === null ? null : ($people[$request->approver_employee_id] ?? null)?->name,
                'level' => $request->current_level,
                'levels' => $request->required_levels,
                'proven' => $request->released_cents === null ? null : Pesos::fromCents(ProofClosing::proven($request->id)),
                'owed' => self::owed($request),
                'returned' => $request->status !== RequestStatus::Settled || $request->returned_cents === null ? null : Pesos::fromCents($request->returned_cents),
                'shortfall' => $shortfall === null ? null : ['id' => $shortfall->id, 'amount' => Pesos::fromCents($shortfall->amount_cents)],
                'parentId' => $request->parent_request_id,
                'overdueResolution' => $request->overdue_resolution?->label(),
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
            ])->all()),
            'lines' => PortalPages::linesOf([$request->id])[$request->id] ?? [],
            'canDecide' => $decides && $waits,
            'canReview' => $decides && $request->status === RequestStatus::InReview,
            'canConfirmReturn' => $decides && $request->status === RequestStatus::Approved && $request->kind === RequestKind::Advance,
            'canPay' => $decides && $request->status === RequestStatus::Approved && $request->kind === RequestKind::Reimbursement,
            'canResolveOverdue' => $decides && $request->isOverdue(),
            // «Someone else decides it» is true but of the owner alone, who decides it themself.
            'ownRequest' => $own && ! $ownerAlone,
        ];
    }

    /**
     * What the person is to return of an advance: what was left over while it waits for its return, or what was not proven
     * of one cancelled after its money was given.
     */
    public static function owed(ExpenseRequest $request): ?string
    {
        $cents = match (true) {
            $request->kind !== RequestKind::Advance => null,
            $request->status === RequestStatus::Approved => ProofClosing::owed($request),
            $request->status === RequestStatus::Cancelled => $request->returned_cents,
            default => null,
        };

        return $cents === null ? null : Pesos::fromCents($cents);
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
     * @return array{release: int, review: int, pay: int, overdue: int, all: int}
     */
    private static function counts(?array $people): array
    {
        $byStatus = self::among($people)->toBase()->select('status')->selectRaw('count(*) as total')->groupBy('status')->orderBy('status')->pluck('total', 'status');
        $of = fn (RequestStatus $status): int => is_int($total = $byStatus->get($status->value)) ? $total : 0;

        return [
            'release' => $of(RequestStatus::AwaitingAccounting),
            'review' => $of(RequestStatus::InReview),
            'pay' => $of(RequestStatus::Approved),
            'overdue' => self::overdue(self::among($people))->count(),
            'all' => array_sum(array_map(fn (mixed $total): int => is_int($total) ? $total : 0, $byStatus->all())),
        ];
    }
}
