<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SatStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Contracts\Areas;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use App\Support\Mxn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The dashboard of Gastos: what was spent in a period, summed first and grouped, then line by line, a page at a time.
 *
 * - «Aprobado»: the amount of the requests their managers and accounting let through (released, in review, approved,
 *   settled; never rejected nor cancelled) asked for in the period, by the day they were asked.
 * - «Comprobado»: the actual lines accounting accepted, of requests not cancelled since, by the day they were spent
 *   (`spent_on`) in the period; «% no
 *   deducible» is the part of it that is not deductible, rounded, and none when nothing was accepted.
 * - «Exceden la política» and the invoices cancelled or unknown to the SAT: the actual lines spent in the period, whatever
 *   accounting said of them.
 * - The advances are a state, today's, not of the period: open (released or in review, by what was given), «Por devolver»
 *   (approved, by what was left over) and «Vencidos» (as the tab of the requests counts them, by what was given).
 * - The groups (centers, areas, people, categories, projects) are of what was proven, the five largest of each; the shares
 *   split it by category to a tenth of a percent, the four largest and the rest as «Otros» when there are more than five.
 * - The trends, with the same filters but their own period: «Aprobado» and «Comprobado» by month as above, and the advances
 *   gone overdue by the month they did (`overdue_at`, by what was given: there is no history of what was overdue at the close
 *   of each month), for the six months up to the period's last; and the advances given each of the last seven days up to
 *   today (`released_at`). Months and days are Mexico City's. The change compares the last month with the one before
 *   (in whole percent, none of nothing; the advances gone overdue by how many more or fewer), only when the period is a
 *   whole month: of half a month against a whole one there is nothing to say.
 *
 * A center or an area is the person's current one, as the roster says it today: a person who moved takes their past
 * expenses with them (no history in this version). The category narrows the lines; a request counts when one of its lines
 * is of it. Other modules are read by their contracts only: the sums are grouped here by person, and each person is placed
 * in a center and an area with one batch read of the roster.
 *
 * @phpstan-type Amount array{count: int, amount: string}
 * @phpstan-type Option array{value: string, label: string}
 * @phpstan-type Group array{key: string, title: string, rows: list<array{id: string, name: string, amount: string, count: int}>}
 * @phpstan-type Sums array<string, array{id: string, name: string, cents: int, count: int}>
 * @phpstan-type Shares array{total: string, rows: list<array{id: string, name: string, amount: string, percent: string}>}
 * @phpstan-type Trends array{months: list<array{month: string, approved: Amount, proven: Amount, overdue: Amount}>, days: list<array{day: string, released: Amount}>, change: array{approved: int|null, proven: int|null, overdue: int|null}}
 * @phpstan-type Line array{id: string, requestId: string, name: string, category: string, project: string|null, spentOn: string, amount: string, status: string, deductible: bool, exceedsPolicy: bool, sat: string|null}
 */
final readonly class DashboardPages
{
    public const int PER_PAGE = 15; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** The largest of each group shown. */
    public const int TOP = 5; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** The months of a trend and the days of the advances given. */
    public const int MONTHS = 6; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public const int DAYS = 7; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** The categories of the shares; past them, the last is «Otros». */
    public const int SHARES = 5; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** The key of a group without its center, area or project. */
    private const string NONE = 'none';

    /** What was let through by the managers and by accounting. */
    private const array APPROVED = [RequestStatus::Released, RequestStatus::InReview, RequestStatus::Approved, RequestStatus::Settled]; // @pest-mutate-ignore: RemoveArrayItem

    /**
     * The lines' totals: what was accepted (of a request not cancelled, each for what was recognized of it), what of it is not deductible and what the company paid with its card and its wallet (C-27), and above the policy or
     * of an invoice the SAT refused.
     */
    private const string LINE_TOTALS = 'count(*) filter (where '.self::PROVEN.') as proven_count, ' // @pest-mutate-ignore: ConcatRemoveLeft,ConcatRemoveRight,ConcatSwitchSides
        .'coalesce(sum('.ExpenseLine::RECOGNIZED.') filter (where '.self::PROVEN.'), 0)::bigint as proven_cents, '
        .'coalesce(sum('.ExpenseLine::RECOGNIZED.') filter (where '.self::PROVEN.' and not deductible), 0)::bigint as non_deductible_cents, '
        .'coalesce(sum('.ExpenseLine::RECOGNIZED.') filter (where '.self::PROVEN.' and paid_with = ?), 0)::bigint as card_cents, '
        .'coalesce(sum('.ExpenseLine::RECOGNIZED.') filter (where '.self::PROVEN.' and paid_with = ?), 0)::bigint as wallet_cents, '
        .'count(*) filter (where exceeds_policy) as exceeding, '
        .'count(*) filter (where sat_status = ?) as cfdi_cancelled, '
        .'count(*) filter (where sat_status = ?) as cfdi_not_found';

    /** A line proven: accepted, of a request not cancelled since. Its bindings: accepted, cancelled. */
    private const string PROVEN = 'status = ? and not exists (select 1 from expense_requests r where r.id = expense_lines.request_id ' // @pest-mutate-ignore: ConcatRemoveLeft,ConcatRemoveRight,ConcatSwitchSides
        .'and r.tenant_id = expense_lines.tenant_id and r.status = ?)';

    /**
     * The advances as they stand: open (released or in review), to return (approved) and overdue (overdue and not resolved:
     * released, or in review waiting on the person); of the last two, what was given less what was accepted of it.
     */
    private const string ADVANCE_TOTALS = 'count(*) filter (where status in (?, ?)) as open_total, ' // @pest-mutate-ignore: ConcatRemoveLeft,ConcatRemoveRight,ConcatSwitchSides
        .'coalesce(sum(released_cents) filter (where status in (?, ?)), 0)::bigint as open_cents, '
        .'count(*) filter (where status = ?) as return_total, '
        .'coalesce(sum('.self::NOT_ACCEPTED.') filter (where status = ?), 0)::bigint as return_cents, '
        .'count(*) filter (where '.self::OVERDUE.') as overdue_total, '
        .'coalesce(sum('.self::NOT_ACCEPTED.') filter (where '.self::OVERDUE.'), 0)::bigint as overdue_cents';

    /**
     * What was given of an advance less what was accepted of what the person paid, never below zero: what the company paid
     * is never owed (C-27). Its bindings: actual, accepted, own.
     */
    private const string NOT_ACCEPTED = 'greatest(0, coalesce(released_cents, 0) - (select coalesce(sum(coalesce(l.accepted_cents, l.amount_cents)), 0) from expense_lines l ' // @pest-mutate-ignore: ConcatRemoveLeft,ConcatRemoveRight,ConcatSwitchSides
        .'where l.request_id = expense_requests.id and l.tenant_id = expense_requests.tenant_id and l.phase = ? and l.status = ? and l.paid_with = ?))';

    /**
     * Overdue and unresolved, as `ExpenseRequest::isOverdue()` says it: released, or in review waiting on the person (a
     * receipt rejected, none left to review). Its bindings: released, in review, then actual and rejected, actual and pending.
     */
    private const string OVERDUE = 'overdue_at is not null and overdue_resolution is null and (status = ? or (status = ? ' // @pest-mutate-ignore: ConcatRemoveLeft,ConcatRemoveRight,ConcatSwitchSides
        .'and exists (select 1 from expense_lines l where l.request_id = expense_requests.id and l.tenant_id = expense_requests.tenant_id and l.phase = ? and l.status = ?) '
        .'and not exists (select 1 from expense_lines l where l.request_id = expense_requests.id and l.tenant_id = expense_requests.tenant_id and l.phase = ? and l.status = ?)))';

    public function __construct(private Roster $roster, private WorkCenters $workCenters, private Areas $areas) {}

    /**
     * @return array{hasRequests: bool, filters: array{from: string, to: string, center: Option|null, area: Option|null, person: Option|null, category: string|null, project: string|null}, categories: list<array{id: string, name: string}>, projects: list<array{id: string, name: string}>, summary: array{approved: Amount, proven: Amount, provenPercent: int|null, nonDeductible: string, nonDeductiblePercent: int|null, exceeding: int, open: Amount, toReturn: Amount, overdue: Amount, cfdiCancelled: int, cfdiNotFound: int}, groups: list<Group>, shares: Shares, trends: Trends, lines: LengthAwarePaginator<int, Line>}
     */
    public function show(DashboardFilters $asked): array
    {
        $scope = $this->scope($asked);
        $filters = $scope['filters'];
        $totals = $this->lineTotals($filters, $scope['people']);
        $advances = $this->advanceTotals($filters, $scope['people']);
        $page = $this->lines($filters, $scope['people'])->orderByDesc('spent_on')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();
        $approved = $this->approved($filters, $scope['people']);
        $sums = $this->sums($filters, $scope);
        $requests = ExpenseRequest::query()->whereKey(array_values(array_unique(array_map(fn (ExpenseLine $line): string => $line->request_id, $page->items()))))->get(['id', 'employee_id', 'project_id'])->keyBy('id');

        return [
            'hasRequests' => $scope['askers'] !== [],
            'filters' => [
                'from' => $filters->from->toDateString(),
                'to' => $filters->to->toDateString(),
                'center' => $scope['center'],
                'area' => $scope['area'],
                'person' => $scope['person'],
                'category' => $filters->categoryId,
                'project' => $filters->projectId,
            ],
            'categories' => self::options($scope['categories']),
            'projects' => self::options($scope['projects']),
            'summary' => [
                'approved' => ['count' => $approved['count'], 'amount' => Mxn::plain($approved['cents'])],
                'proven' => ['count' => $totals['provenCount'], 'amount' => Mxn::plain($totals['provenCents'])],
                'provenPercent' => self::percent($totals['provenCents'], $approved['cents']),
                'nonDeductible' => Mxn::plain($totals['nonDeductibleCents']),
                'nonDeductiblePercent' => self::percent($totals['nonDeductibleCents'], $totals['provenCents']),
                'exceeding' => $totals['exceeding'],
                'cfdiCancelled' => $totals['cfdiCancelled'],
                'cfdiNotFound' => $totals['cfdiNotFound'],
                'open' => ['count' => $advances['openCount'], 'amount' => Mxn::plain($advances['openCents'])],
                'toReturn' => ['count' => $advances['returnCount'], 'amount' => Mxn::plain($advances['returnCents'])],
                'overdue' => ['count' => $advances['overdueCount'], 'amount' => Mxn::plain($advances['overdueCents'])],
            ],
            'groups' => self::groups($sums),
            'shares' => self::shares($sums['categories']),
            'trends' => $this->trends($filters, $scope['people']),
            'lines' => $page->through(function (ExpenseLine $line) use ($requests, $scope): array {
                $request = $requests->get($line->request_id);

                return [
                    'id' => $line->id,
                    'requestId' => $line->request_id,
                    'name' => ($scope['askers'][$request->employee_id ?? ''] ?? null)->name ?? '',
                    'category' => $scope['categories'][$line->category_id] ?? '',
                    'project' => $scope['projects'][$request->project_id ?? ''] ?? null,
                    'spentOn' => $line->spent_on?->toDateString() ?? '',
                    'amount' => Mxn::plain($line->amount_cents),
                    'status' => $line->status->value,
                    'deductible' => $line->deductible,
                    'exceedsPolicy' => $line->exceeds_policy,
                    'sat' => $line->sat_status?->value,
                ];
            }),
        ];
    }

    /**
     * The filters the company has, named; who asked for something, placed in their center and area; and the people the
     * center, area and person narrow to (null for everybody).
     *
     * @return array{filters: DashboardFilters, askers: array<string, RosterEntry>, people: list<string>|null, center: Option|null, area: Option|null, person: Option|null, centers: array<string, string>, categories: array<string, string>, projects: array<string, string>}
     */
    public function scope(DashboardFilters $asked): array
    {
        // ponytail: every person who ever asked is read once per page; a company with tens of thousands of them would
        // narrow this read by the period first.
        $askers = $this->roster->findMany(array_values(array_filter(ExpenseRequest::query()->distinct()->pluck('employee_id')->all(), is_string(...))));
        $centers = array_column(array_map(fn (WorkCenterSummary $center): array => [$center->id, $center->name], $this->workCenters->all()), 1, 0);
        // Every category and project of the company, archived ones included: past expenses keep theirs.
        $categories = ExpenseCategory::query()->orderBy('name')->orderBy('id')->get(['id', 'name'])->mapWithKeys(fn (ExpenseCategory $category): array => [$category->id => $category->name])->all();
        $projects = ExpenseProject::query()->orderBy('name')->orderBy('id')->get(['id', 'name'])->mapWithKeys(fn (ExpenseProject $project): array => [$project->id => $project->name])->all();
        $areaName = $asked->areaId === null ? null : $this->areas->name($asked->areaId);
        $personName = $asked->personId === null ? null : ($askers[$asked->personId] ?? $this->roster->find($asked->personId))?->name;
        $filters = $asked->keeping(
            isset($centers[$asked->centerId ?? '']) ? $asked->centerId : null,
            $areaName === null ? null : $asked->areaId,
            $personName === null ? null : $asked->personId,
            isset($categories[$asked->categoryId ?? '']) ? $asked->categoryId : null,
            isset($projects[$asked->projectId ?? '']) ? $asked->projectId : null,
        );
        $narrowed = $filters->centerId !== null || $filters->areaId !== null || $filters->personId !== null;

        return [
            'filters' => $filters,
            'askers' => $askers,
            'people' => $narrowed ? array_keys(array_filter($askers, fn (RosterEntry $person): bool => ($filters->centerId === null || $person->workCenterId === $filters->centerId)
                && ($filters->areaId === null || $person->areaId === $filters->areaId)
                && ($filters->personId === null || $person->id === $filters->personId))) : null,
            'center' => $filters->centerId === null ? null : ['value' => $filters->centerId, 'label' => $centers[$filters->centerId]],
            'area' => $filters->areaId === null || $areaName === null ? null : ['value' => $filters->areaId, 'label' => $areaName],
            'person' => $filters->personId === null || $personName === null ? null : ['value' => $filters->personId, 'label' => $personName],
            'centers' => $centers,
            'categories' => $categories,
            'projects' => $projects,
        ];
    }

    /**
     * The actual lines spent in the period of the requests the filters keep.
     *
     * @param  list<string>|null  $people
     * @return Builder<ExpenseLine>
     */
    public function lines(DashboardFilters $filters, ?array $people): Builder
    {
        return ExpenseLine::query()
            ->where('phase', LinePhase::Actual)
            ->whereBetween('spent_on', [$filters->from->toDateString(), $filters->to->toDateString()])
            ->when($filters->categoryId !== null, fn (Builder $lines) => $lines->where('category_id', $filters->categoryId))
            ->whereIn('request_id', $this->requests($filters, $people)->select('id'));
    }

    /**
     * The lines proven in the period of the requests the filters keep: accepted, of a request not cancelled since.
     *
     * @param  list<string>|null  $people
     * @return Builder<ExpenseLine>
     */
    public function proven(DashboardFilters $filters, ?array $people): Builder
    {
        return $this->lines($filters, $people)->where('status', LineStatus::Accepted)
            ->whereNotIn('request_id', ExpenseRequest::query()->where('status', RequestStatus::Cancelled)->select('id'));
    }

    /**
     * @param  list<string>|null  $people
     * @return Builder<ExpenseRequest>
     */
    private function requests(DashboardFilters $filters, ?array $people): Builder
    {
        return ExpenseRequest::query()
            ->when($people !== null, fn (Builder $requests) => $requests->among('expense_requests.employee_id', $people ?? []))
            ->when($filters->projectId !== null, fn (Builder $requests) => $requests->where('project_id', $filters->projectId))
            ->when($filters->categoryId !== null, fn (Builder $requests) => $requests->whereExists(fn (QueryBuilder $lines) => $lines->from('expense_lines')
                ->whereColumn('expense_lines.request_id', 'expense_requests.id')
                ->whereColumn('expense_lines.tenant_id', 'expense_requests.tenant_id')
                ->where('expense_lines.category_id', $filters->categoryId)));
    }

    /**
     * @param  list<string>|null  $people
     * @return array{count: int, cents: int}
     */
    private function approved(DashboardFilters $filters, ?array $people): array
    {
        $timezone = config()->string('app.display_timezone');
        $row = $this->requests($filters, $people)
            ->whereIn('status', self::APPROVED)
            ->where('created_at', '>=', $filters->from->shiftTimezone($timezone)->startOfDay()->utc())
            ->where('created_at', '<', $filters->to->shiftTimezone($timezone)->addDay()->startOfDay()->utc())
            ->toBase()->selectRaw('count(*) as total, coalesce(sum(amount_cents), 0)::bigint as cents')->first();

        return ['count' => self::int($row?->total), 'cents' => self::int($row?->cents)];
    }

    /**
     * The actual lines' totals, in whole cents: what was accepted (of a request not cancelled), what of it is not deductible,
     * what of it the company paid with its card and with its wallet (C-27), and above the policy or of an invoice the SAT refused.
     *
     * @param  list<string>|null  $people
     * @return array{provenCount: int, provenCents: int, nonDeductibleCents: int, cardCents: int, walletCents: int, exceeding: int, cfdiCancelled: int, cfdiNotFound: int}
     */
    public function lineTotals(DashboardFilters $filters, ?array $people): array
    {
        $proven = [LineStatus::Accepted->value, RequestStatus::Cancelled->value];
        $row = $this->lines($filters, $people)->toBase()->selectRaw(self::LINE_TOTALS, [...$proven, ...$proven, ...$proven, ...$proven, PaidWith::CompanyCard->value, ...$proven, PaidWith::CompanyWallet->value, SatStatus::Cancelled->value, SatStatus::NotFound->value])->first();

        return [
            'provenCount' => self::int($row?->proven_count),
            'provenCents' => self::int($row?->proven_cents),
            'nonDeductibleCents' => self::int($row?->non_deductible_cents),
            'cardCents' => self::int($row?->card_cents),
            'walletCents' => self::int($row?->wallet_cents),
            'exceeding' => self::int($row?->exceeding),
            'cfdiCancelled' => self::int($row?->cfdi_cancelled),
            'cfdiNotFound' => self::int($row?->cfdi_not_found),
        ];
    }

    /**
     * The advances as they stand today, in whole cents: open, and to return and overdue (what was given less what was
     * accepted of it).
     *
     * @param  list<string>|null  $people
     * @return array{openCount: int, openCents: int, returnCount: int, returnCents: int, overdueCount: int, overdueCents: int}
     */
    public function advanceTotals(DashboardFilters $filters, ?array $people): array
    {
        $released = RequestStatus::Released->value;
        $approved = RequestStatus::Approved->value;
        $open = [$released, RequestStatus::InReview->value];
        $actual = LinePhase::Actual->value;
        $overdue = [...$open, $actual, LineStatus::Rejected->value, $actual, LineStatus::Pending->value];
        $accepted = [$actual, LineStatus::Accepted->value, PaidWith::Own->value];
        $row = $this->requests($filters, $people)->where('kind', RequestKind::Advance)->toBase()
            ->selectRaw(self::ADVANCE_TOTALS, [...$open, ...$open, $approved, ...$accepted, $approved, ...$overdue, ...$accepted, ...$overdue])
            ->first();

        return [
            'openCount' => self::int($row?->open_total),
            'openCents' => self::int($row?->open_cents),
            'returnCount' => self::int($row?->return_total),
            'returnCents' => self::int($row?->return_cents),
            'overdueCount' => self::int($row?->overdue_total),
            'overdueCents' => self::int($row?->overdue_cents),
        ];
    }

    /**
     * What was proven (accepted, of a request not cancelled), by person, project and category in one read, then summed by
     * each group.
     *
     * @param  array{askers: array<string, RosterEntry>, people: list<string>|null, centers: array<string, string>, categories: array<string, string>, projects: array<string, string>}  $scope
     * @return array{centers: Sums, areas: Sums, people: Sums, categories: Sums, projects: Sums}
     */
    private function sums(DashboardFilters $filters, array $scope): array
    {
        $rows = $this->lines($filters, $scope['people'])
            ->where('expense_lines.status', LineStatus::Accepted)
            ->join('expense_requests', fn (JoinClause $join) => $join->on('expense_requests.id', '=', 'expense_lines.request_id')->on('expense_requests.tenant_id', '=', 'expense_lines.tenant_id'))
            ->where('expense_requests.status', '<>', RequestStatus::Cancelled->value)
            ->toBase()
            ->select('expense_requests.employee_id', 'expense_requests.project_id', 'expense_lines.category_id')
            ->selectRaw('count(*) as total, sum(coalesce(expense_lines.accepted_cents, expense_lines.amount_cents))::bigint as cents')
            ->groupBy('expense_requests.employee_id', 'expense_requests.project_id', 'expense_lines.category_id')
            ->get();
        $by = ['centers' => [], 'areas' => [], 'people' => [], 'categories' => [], 'projects' => []];

        foreach ($rows as $row) {
            $employeeId = is_string($row->employee_id) ? $row->employee_id : '';
            $person = $scope['askers'][$employeeId] ?? null;
            $categoryId = is_string($row->category_id) ? $row->category_id : '';
            $projectId = is_string($row->project_id) ? $row->project_id : self::NONE;
            // By id, never by name: two people (or areas) of the same name are two rows.
            $keys = [
                'centers' => [$person->workCenterId ?? self::NONE, $scope['centers'][$person->workCenterId ?? ''] ?? ''],
                'areas' => [$person->areaId ?? self::NONE, $person->areaName ?? ''],
                'people' => [$employeeId, $person->name ?? ''],
                'categories' => [$categoryId, $scope['categories'][$categoryId] ?? ''],
                'projects' => [$projectId, $projectId === self::NONE ? 'Sin proyecto' : $scope['projects'][$projectId] ?? ''],
            ];

            foreach ($keys as $group => [$id, $name]) {
                $by[$group][$id] ??= ['id' => $id, 'name' => $name, 'cents' => 0, 'count' => 0];
                $by[$group][$id]['cents'] += self::int($row->cents);
                $by[$group][$id]['count'] += self::int($row->total);
            }
        }

        return $by;
    }

    /**
     * @param  array{centers: Sums, areas: Sums, people: Sums, categories: Sums, projects: Sums}  $by
     * @return list<Group>
     */
    private static function groups(array $by): array
    {
        $titles = ['centers' => 'Centros de trabajo', 'areas' => 'Áreas', 'people' => 'Personas', 'categories' => 'Categorías', 'projects' => 'Proyectos'];

        return array_map(fn (string $key): array => ['key' => $key, 'title' => $titles[$key], 'rows' => array_map(
            fn (array $sum): array => ['id' => $sum['id'], 'name' => $sum['name'], 'amount' => Mxn::plain($sum['cents']), 'count' => $sum['count']],
            array_slice(self::largest($by[$key]), 0, self::TOP),
        )], array_keys($titles));
    }

    /**
     * What was proven by category: each one's part of the total to a tenth of a percent, the largest first; past five, the
     * four largest and the rest together as «Otros».
     *
     * @param  Sums  $sums
     * @return Shares
     */
    private static function shares(array $sums): array
    {
        $total = array_sum(array_column($sums, 'cents'));
        $rows = self::largest($sums);

        if (count($rows) > self::SHARES) {
            $rest = array_slice($rows, self::SHARES - 1);
            $rows = [...array_slice($rows, 0, self::SHARES - 1), ['id' => 'others', 'name' => 'Otros', 'cents' => array_sum(array_column($rest, 'cents')), 'count' => 0]];
        }

        return ['total' => Mxn::plain($total), 'rows' => $total === 0 ? [] : array_map(fn (array $sum): array => [
            'id' => $sum['id'],
            'name' => $sum['name'],
            'amount' => Mxn::plain($sum['cents']),
            'percent' => number_format(100 * $sum['cents'] / $total, 1, '.', ''),
        ], $rows)];
    }

    /**
     * The largest first; of the same amount, by name and then id.
     *
     * @param  Sums  $sums
     * @return list<array{id: string, name: string, cents: int, count: int}>
     */
    private static function largest(array $sums): array
    {
        usort($sums, fn (array $a, array $b): int => [$b['cents'], $a['name'], $a['id']] <=> [$a['cents'], $b['name'], $b['id']]);

        return $sums;
    }

    /**
     * The six months up to the period's last (approved, proven, gone overdue) and the seven days up to today (advances
     * given): one grouped read each, never one per month.
     *
     * @param  list<string>|null  $people
     * @return Trends
     */
    private function trends(DashboardFilters $filters, ?array $people): array
    {
        $timezone = config()->string('app.display_timezone');
        $last = $filters->to->startOfMonth();
        $months = array_map(fn (int $back): string => $last->subMonthsNoOverflow($back)->format('Y-m'), range(self::MONTHS - 1, 0));
        [$first, $next] = [$last->subMonthsNoOverflow(self::MONTHS - 1), $last->addMonthNoOverflow()];
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $days = array_map(fn (int $back): string => $today->subDays($back)->toDateString(), range(self::DAYS - 1, 0));
        $advances = fn (): QueryBuilder => $this->requests($filters, $people)->where('kind', RequestKind::Advance)->toBase();
        $approved = self::series($months, $this->requests($filters, $people)->whereIn('status', self::APPROVED)
            ->where('created_at', '>=', $first->utc())->where('created_at', '<', $next->utc())->toBase()
            ->selectRaw("to_char(created_at at time zone ?, 'YYYY-MM') as bucket, count(*) as total, coalesce(sum(amount_cents), 0)::bigint as cents", [$timezone]));
        $proven = self::series($months, $this->proven($filters->spanning($first, $next->subDay()), $people)->toBase()
            ->selectRaw("to_char(spent_on, 'YYYY-MM') as bucket, count(*) as total, coalesce(sum(".ExpenseLine::RECOGNIZED.'), 0)::bigint as cents'));
        $overdue = self::series($months, $advances()->where('overdue_at', '>=', $first->utc())->where('overdue_at', '<', $next->utc())
            ->selectRaw("to_char(overdue_at at time zone ?, 'YYYY-MM') as bucket, count(*) as total, coalesce(sum(released_cents), 0)::bigint as cents", [$timezone]));
        $released = self::series($days, $advances()->where('released_at', '>=', $today->subDays(self::DAYS - 1)->utc())->where('released_at', '<', $today->addDay()->utc())
            ->selectRaw("to_char(released_at at time zone ?, 'YYYY-MM-DD') as bucket, count(*) as total, coalesce(sum(released_cents), 0)::bigint as cents", [$timezone]));
        $whole = $filters->from->equalTo($last) && $filters->to->equalTo($last->endOfMonth()->startOfDay());
        [$now, $before] = [self::MONTHS - 1, self::MONTHS - 2];

        return [
            'months' => array_map(fn (int $i): array => ['month' => $months[$i], 'approved' => self::amount($approved[$i]), 'proven' => self::amount($proven[$i]), 'overdue' => self::amount($overdue[$i])], range(0, self::MONTHS - 1)),
            'days' => array_map(fn (int $i): array => ['day' => $days[$i], 'released' => self::amount($released[$i])], range(0, self::DAYS - 1)),
            'change' => [
                'approved' => $whole ? self::change($approved[$now]['cents'], $approved[$before]['cents']) : null,
                'proven' => $whole ? self::change($proven[$now]['cents'], $proven[$before]['cents']) : null,
                'overdue' => $whole ? $overdue[$now]['count'] - $overdue[$before]['count'] : null,
            ],
        ];
    }

    /**
     * A grouped read laid on its buckets in order: nothing of a bucket is zero.
     *
     * @param  list<string>  $buckets
     * @return list<array{count: int, cents: int}>
     */
    private static function series(array $buckets, QueryBuilder $read): array
    {
        $by = [];

        foreach ($read->groupBy('bucket')->get() as $row) {
            $by[is_string($row->bucket) ? $row->bucket : ''] = ['count' => self::int($row->total), 'cents' => self::int($row->cents)];
        }

        return array_map(fn (string $bucket): array => $by[$bucket] ?? ['count' => 0, 'cents' => 0], $buckets);
    }

    /**
     * @param  array{count: int, cents: int}  $tally
     * @return Amount
     */
    private static function amount(array $tally): array
    {
        return ['count' => $tally['count'], 'amount' => Mxn::plain($tally['cents'])];
    }

    /** How much the month moved against the one before, in whole percent rounded half away from zero; none of nothing. */
    private static function change(int $now, int $before): ?int
    {
        return $before === 0 ? null : (int) round(100 * ($now - $before) / $before);
    }

    /** The part, in whole percent rounded half up; none of nothing. */
    private static function percent(int $part, int $whole): ?int
    {
        return $whole === 0 ? null : intdiv(200 * $part + $whole, 2 * $whole);
    }

    /**
     * @param  array<string, string>  $names
     * @return list<array{id: string, name: string}>
     */
    private static function options(array $names): array
    {
        return array_map(fn (string $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($names), $names);
    }

    private static function int(mixed $value): int
    {
        return is_int($value) ? $value : 0;
    }
}
