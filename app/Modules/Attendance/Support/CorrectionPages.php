<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Models\User;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterQuery;
use App\Modules\Tenancy\Contracts\Timezones;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use LogicException;

/**
 * What the queue of correction requests sends to the browser: the days of one tab (CorrectionDays), the one that has waited
 * longest first, 25 at a time, searched by the person's name, with how many days there are in each tab. Each row: who (name
 * and job title, from the Roster), the day, how long it waits, how it stands and its requests: those waiting in a day with
 * any, else all but a rejected one whose mark was asked again and approved. Each request: the time asked and the mark's time
 * before it (local), the type, the reason and RH's note (both only for whoever manages attendance: free text that may be
 * medical). Never a position or a device.
 *
 * With `status` `offline` or `not_accepted` the tab is that of the marks made without a connection (OfflineMarkPages).
 *
 * One day is in view (`selectedId`, `detail`): that of the request asked for by id, of any tab, or the first of the page.
 * Its detail is its row plus the record of that day and what approving it would do (CorrectionPreview), and who resolved it.
 */
final readonly class CorrectionPages
{
    private const int PER_PAGE = 25; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private Roster $roster, private Timezones $zones, private OfflineMarkPages $offline) {}

    /**
     * @return array<string, mixed>
     */
    public function index(string $status, string $search, string $requestId = '', string $flags = ''): array
    {
        $counts = $this->counts();

        // The tabs of the marks made without a connection have their own rows: `offlineMarks`, not `requests`.
        if (in_array($status, ['offline', 'not_accepted'], true)) {
            return [...$this->offline->index($status, $search, $flags === 'none', $requestId), 'status' => $status, 'counts' => $counts];
        }

        $tab = CorrectionStatus::tryFrom($status) ?? CorrectionStatus::Pending;
        $page = CorrectionDays::inTab($tab)
            ->when($search !== '', fn (Builder $query) => $query->whereIn('employee_id', $this->roster->matchingIds(new RosterQuery(search: $search))))
            ->orderBy('since')->orderBy('id')
            ->paginate(self::PER_PAGE)->appends(['status' => $tab->value, 'q' => $search]);
        $keys = array_values(array_map(function (mixed $row): array {
            $day = CorrectionDays::row($row);

            return ['employeeId' => $day['employeeId'], 'day' => $day['day']];
        }, $page->items()));
        $asked = Str::isUuid($requestId) ? CorrectionRequest::query()->find($requestId) : null;

        if ($asked !== null) {
            $keys[] = ['employeeId' => $asked->employee_id, 'day' => $asked->dayDate()];
        }

        $days = $this->days($keys);
        [$rows, $zones] = $this->rows($days);
        $key = $asked === null ? array_key_first($days) : self::key($asked->employee_id, $asked->dayDate());
        $selected = $key === null ? null : $rows[$key];

        return [
            'status' => $tab->value,
            'filters' => ['q' => $search],
            'counts' => $counts,
            'requests' => $page->through(function (mixed $row) use ($rows): array {
                $day = CorrectionDays::row($row);

                return $rows[self::key($day['employeeId'], $day['day'])];
            }),
            'selectedId' => $selected['id'] ?? null,
            'detail' => $key === null ? null : [...$rows[$key], ...CorrectionPreview::of($days[$key], $zones[$key]), ...$this->resolution($days[$key], $zones[$key])],
            'canResolve' => Gate::allows('manage-attendance'),
        ];
    }

    /**
     * How many there are of each tab: the days of requests and the marks made without a connection.
     *
     * @return array<string, int>
     */
    private function counts(): array
    {
        $days = CorrectionDays::counts();

        return [
            ...array_combine(
                array_map(fn (CorrectionStatus $case): string => $case->value, CorrectionStatus::cases()),
                array_map(fn (CorrectionStatus $case): int => $days[$case->value] ?? 0, CorrectionStatus::cases()),
            ),
            ...$this->offline->counts(),
        ];
    }

    /**
     * All the requests of each day, by its key and in the order of the keys, each day in the order the record has its marks (the
     * time proposed for one added): a time asked that does not fit never reorders the day. One query.
     *
     * @param  list<array{employeeId: string, day: string}>  $keys
     * @return array<string, non-empty-list<CorrectionRequest>>
     */
    private function days(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $requests = CorrectionRequest::query()->where(function (EloquentBuilder $query) use ($keys): void {
            foreach ($keys as $key) {
                $query->orWhere(fn (EloquentBuilder $day) => $day->where('employee_id', $key['employeeId'])->whereRaw(CorrectionDays::DAY.' = ?', [$key['day']]));
            }
        })->orderByRaw('coalesce((select marked_at from attendance_marks where attendance_marks.id = attendance_correction_requests.mark_id), proposed_at)')
            ->orderBy('proposed_at')->orderBy('id')->get();
        $found = [];

        foreach ($requests as $request) {
            $found[self::key($request->employee_id, $request->dayDate())][] = $request;
        }

        $days = [];

        foreach ($keys as $key) {
            $id = self::key($key['employeeId'], $key['day']);
            $days[$id] = $found[$id] ?? throw new LogicException("Day [{$id}] has no requests.");
        }

        return $days;
    }

    private static function key(string $employeeId, string $day): string
    {
        return "{$employeeId} {$day}";
    }

    /**
     * What a day shows: what waits, or else all but a rejected request whose mark (or the type added) was asked again after
     * and approved, which says nothing of the day any more.
     *
     * @param  non-empty-list<CorrectionRequest>  $requests
     * @return array{string, non-empty-list<CorrectionRequest>} how the day stands and its requests
     */
    private static function standing(array $requests): array
    {
        $of = fn (CorrectionStatus $status): array => array_values(array_filter($requests, fn (CorrectionRequest $request): bool => $request->status === $status));
        $pending = $of(CorrectionStatus::Pending);

        if ($pending !== []) {
            return ['pending', $pending];
        }

        $approved = $of(CorrectionStatus::Approved);

        if ($approved === []) {
            return ['rejected', $requests];
        }

        $standing = array_values(array_filter($of(CorrectionStatus::Rejected), fn (CorrectionRequest $rejected): bool => ! $rejected->supersededIn($requests)));
        $shown = array_values(array_filter($requests, fn (CorrectionRequest $request): bool => $request->status === CorrectionStatus::Approved || in_array($request, $standing, true)));

        return [$standing === [] ? 'approved' : 'partial', $shown === [] ? $requests : $shown];
    }

    /**
     * Each day as the browser reads it, by key: its person and the marks' times before, in one query for the people, one for
     * the marks and one for the zones, whatever their number.
     *
     * @param  array<string, non-empty-list<CorrectionRequest>>  $days
     * @return array{array<string, array{id: string, person: array{name: string, jobTitle: string}, day: string, askedAt: string, ageDays: int, status: string, items: list<array{id: string, markId: string|null, type: string, requestedAt: string, previousAt: string|null, status: string, reason: string|null, note: string|null}>}>, array<string, string>} the rows and the zone of each day's person, both by key
     */
    private function rows(array $days): array
    {
        $requests = array_merge([], ...array_values($days));
        $people = $this->roster->findMany(array_values(array_unique(array_map(fn (CorrectionRequest $request): string => $request->employee_id, $requests))));
        $markIds = array_values(array_filter(array_map(fn (CorrectionRequest $request): ?string => $request->mark_id, $requests)));
        $marks = AttendanceMark::query()->whereIn('id', $markIds)->get(['id', 'marked_at', 'timezone'])->keyBy('id');
        // Each person's center's zone, in one query whatever their number.
        $zones = $this->zones->forCenters(array_values(array_unique(array_map(fn ($person): string => $person->workCenterId, $people))));
        // What a person wrote and what RH answered is free text, and may be medical: only whoever manages it reads it.
        $manage = Gate::allows('manage-attendance');
        $rows = [];
        $dayZones = [];

        foreach ($days as $key => $all) {
            $person = $people[$all[0]->employee_id] ?? null;
            // The hour where the mark was taken, the time asked and the one before; a mark added, the person's center's.
            $zone = $dayZones[$key] = $person === null ? $this->zones->forTenant() : $zones[$person->workCenterId];
            [$status, $shown] = self::standing($all);
            $waited = $shown;
            usort($waited, fn (CorrectionRequest $a, CorrectionRequest $b): int => [$a->created_at, $a->proposed_at, $a->id] <=> [$b->created_at, $b->proposed_at, $b->id]);
            $rows[$key] = [
                'id' => $waited[0]->id,
                'person' => ['name' => $person->name ?? '—', 'jobTitle' => $person->jobTitle ?? ''],
                'day' => $all[0]->dayDate(),
                'askedAt' => $waited[0]->created_at->setTimezone($zone)->format('Y-m-d H:i'),
                'ageDays' => (int) $waited[0]->created_at->setTimezone($zone)->startOfDay()->diffInDays(CarbonImmutable::now($zone)->startOfDay()),
                'status' => $status,
                'items' => array_map(function (CorrectionRequest $request) use ($marks, $zone, $manage): array {
                    $mark = $request->mark_id === null ? null : $marks->get($request->mark_id);

                    return [
                        'id' => $request->id,
                        'markId' => $request->mark_id,
                        'type' => $request->type->value,
                        // In the zone of the mark it corrects, as the person asked it and as its time before is shown.
                        'requestedAt' => $request->proposed_at->setTimezone($mark->timezone ?? $zone)->format('Y-m-d H:i'),
                        // The mark's time when it was asked: after an approval, the time before the correction.
                        'previousAt' => $mark === null ? null : $mark->marked_at?->setTimezone($mark->timezone)->format('Y-m-d H:i'),
                        'status' => $request->status->value,
                        'reason' => $manage ? $request->reason : null,
                        'note' => $manage ? $request->note : null,
                    ];
                }, $shown),
            ];
        }

        return [$rows, $dayZones];
    }

    /**
     * Who resolved the day last and when (local), once nothing of it waits.
     *
     * @param  non-empty-list<CorrectionRequest>  $requests
     * @return array{resolvedBy: string|null, resolvedAt: string|null, oneNotice: bool}
     */
    private function resolution(array $requests, string $zone): array
    {
        $resolved = array_values(array_filter($requests, fn (CorrectionRequest $request): bool => $request->resolved_at !== null));

        if (count($resolved) !== count($requests)) {
            return ['resolvedBy' => null, 'resolvedAt' => null, 'oneNotice' => false];
        }

        usort($resolved, fn (CorrectionRequest $a, CorrectionRequest $b): int => $b->resolved_at <=> $a->resolved_at);

        return [
            'resolvedBy' => User::query()->find($resolved[0]->resolved_by)?->name,
            'resolvedAt' => $resolved[0]->resolved_at?->setTimezone($zone)->format('Y-m-d H:i'),
            // One resolution, one notice (CorrectionResolved): all of it at the same instant.
            'oneNotice' => count(array_unique(array_map(fn (CorrectionRequest $request): ?int => $request->resolved_at?->getTimestamp(), $resolved))) === 1,
        ];
    }
}
