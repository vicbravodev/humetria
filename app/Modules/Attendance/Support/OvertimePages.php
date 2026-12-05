<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Models\User;
use App\Modules\Attendance\Enums\OvertimeStatus;
use App\Modules\Attendance\Models\OvertimeDay;
use App\Modules\Attendance\Models\OvertimeDecision;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterQuery;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * What «Horas extra» sends to the browser (criterio 2.10): the days with overtime of whoever's base center asks to authorize
 * it (OvertimeRules::days), in `days`, 25 at a time, searched by the person's name. `pending` from the oldest day,
 * `decided` from the newest, with the last decision's reason (only for whoever manages attendance) and who took it. Each
 * row says whether its week went past the internal cap of the person's base center (criterio 2.3), summed from the table.
 */
final readonly class OvertimePages
{
    private const int PER_PAGE = 25;

    public function __construct(private Roster $roster, private WorkCenters $centers) {}

    /**
     * @return array<string, mixed>
     */
    public function index(string $tab, string $search): array
    {
        $tab = $tab === 'decided' ? 'decided' : 'pending';
        $days = OvertimeRules::days();
        $pending = fn (): Builder => (clone $days)->where('status', OvertimeStatus::Pending->value);
        $decided = fn (): Builder => (clone $days)->where('status', '!=', OvertimeStatus::Pending->value);
        $shown = $tab === 'pending' ? $pending() : $decided();
        $page = (clone $shown)->orderBy('date', $tab === 'pending' ? 'asc' : 'desc')
            ->when($search !== '', fn (Builder $query) => $query->among('employee_id', $this->roster->matchingIds(new RosterQuery(employeeIds: self::people($shown), search: $search))))
            ->orderBy('employee_id')
            ->paginate(self::PER_PAGE)->appends(['tab' => $tab, 'search' => $search]);
        $rows = array_values($page->items());

        return [
            'tab' => $tab,
            'search' => $search,
            'counts' => ['pending' => $pending()->count(), 'decided' => $decided()->count()],
            'required' => OvertimeRules::anyRequires(),
            'canDecide' => Gate::allows('manage-attendance'),
            'days' => $page->through($this->rows($rows)),
        ];
    }

    /**
     * The people with a day in the tab: the only ones the search asks the roster about, whoever left included. One query.
     *
     * @param  Builder<OvertimeDay>  $days
     * @return list<string>
     */
    private static function people(Builder $days): array
    {
        return array_values((clone $days)->distinct()->get(['employee_id'])->map(fn (OvertimeDay $day): string => $day->employee_id)->all());
    }

    /**
     * How each day of the page is drawn, read for all of them at once.
     *
     * @param  list<OvertimeDay>  $rows
     * @return Closure(OvertimeDay): array<string, mixed>
     */
    private function rows(array $rows): Closure
    {
        $people = $this->roster->findMany(array_values(array_unique(array_map(fn (OvertimeDay $day): string => $day->employee_id, $rows))));
        $centers = array_column(array_map(fn (WorkCenterSummary $center): array => ['id' => $center->id, 'name' => $center->name], $this->centers->all()), 'name', 'id');
        $caps = self::overCaps($rows, array_map(fn ($person): string => $person->workCenterId, $people));
        $decisions = self::lastDecisions(array_values(array_filter($rows, fn (OvertimeDay $day): bool => $day->status !== OvertimeStatus::Pending)));
        $deciders = $decisions === [] ? [] : User::query()->whereIn('id', array_unique(array_column($decisions, 'decided_by')))->pluck('name', 'id')->all();
        $readsReason = Gate::allows('manage-attendance');

        return function (OvertimeDay $day) use ($people, $centers, $caps, $decisions, $deciders, $readsReason): array {
            $person = $people[$day->employee_id] ?? null;
            $decision = $day->status === OvertimeStatus::Pending ? null : ($decisions[$day->employee_id.'|'.$day->date] ?? null);

            return [
                'employeeId' => $day->employee_id,
                'name' => $person->name ?? '—',
                'center' => $centers[$person->workCenterId ?? ''] ?? null,
                'date' => $day->date,
                'minutes' => $day->minutes,
                'status' => $day->status->value,
                'reason' => $readsReason ? $decision['reason'] ?? null : null,
                'decidedBy' => $decision === null ? null : $deciders[$decision['decided_by']] ?? null,
                'overInternalCap' => $caps[$day->employee_id.'|'.$day->date] ?? null,
            ];
        };
    }

    /**
     * The hours of the internal cap each day's week went past: the minutes of the table in that week, Monday to Sunday,
     * whatever their state, against the cap of the person's base center read today (6:00 with a cap of 6 is not past it).
     * One query for the page, besides the rules: at most seven rows a person and week.
     *
     * @param  list<OvertimeDay>  $rows
     * @param  array<string, string>  $bases  the base center of each person, by employee id
     * @return array<string, int> by «employee id|date», only the days whose week went past
     */
    private static function overCaps(array $rows, array $bases): array
    {
        $rules = array_filter(BaseRules::of($bases), fn ($policy): bool => $policy->internal_overtime_cap_hours !== null);
        $capped = array_values(array_filter($rows, fn (OvertimeDay $day): bool => isset($rules[$day->employee_id])));

        if ($capped === []) {
            return [];
        }

        $dates = array_map(fn (OvertimeDay $day): string => $day->date, $capped);
        $sums = [];

        foreach (OvertimeDay::query()
            ->whereIn('employee_id', array_unique(array_map(fn (OvertimeDay $day): string => $day->employee_id, $capped)))
            ->whereBetween('date', [CarbonImmutable::parse(min($dates))->startOfWeek(CarbonInterface::MONDAY)->toDateString(), CarbonImmutable::parse(max($dates))->endOfWeek(CarbonInterface::SUNDAY)->toDateString()])
            ->get(['employee_id', 'date', 'minutes']) as $day) {
            $week = $day->employee_id.'|'.CarbonImmutable::parse($day->date)->startOfWeek(CarbonInterface::MONDAY)->toDateString();
            $sums[$week] = ($sums[$week] ?? 0) + $day->minutes;
        }

        $over = [];

        foreach ($capped as $day) {
            $cap = $rules[$day->employee_id]->internal_overtime_cap_hours ?? 0;

            if (($sums[$day->employee_id.'|'.CarbonImmutable::parse($day->date)->startOfWeek(CarbonInterface::MONDAY)->toDateString()] ?? 0) > $cap * 60) {
                $over[$day->employee_id.'|'.$day->date] = $cap;
            }
        }

        return $over;
    }

    /**
     * The last decision (by `seq`) of each decided day: the one its state comes from. One query.
     *
     * @param  list<OvertimeDay>  $rows
     * @return array<string, array{reason: string, decided_by: int}> by «employee id|date»
     */
    private static function lastDecisions(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $last = [];

        foreach (OvertimeDecision::query()
            ->whereIn('employee_id', array_unique(array_map(fn (OvertimeDay $day): string => $day->employee_id, $rows)))
            ->whereIn('date', array_unique(array_map(fn (OvertimeDay $day): string => $day->date, $rows)))
            ->orderBy('seq')->get(['employee_id', 'date', 'reason', 'decided_by']) as $decision) {
            $last[$decision->employee_id.'|'.$decision->date] = ['reason' => $decision->reason, 'decided_by' => $decision->decided_by];
        }

        return $last;
    }
}
