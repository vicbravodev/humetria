<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Data\WeekSummary;
use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\OverLimit;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePersonCenter;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Leave\Contracts\Absences;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Organization\Data\RosterQuery;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

/**
 * What RH's overview of the registro sends to the browser: one week (the last that ended unless another is asked for,
 * never one to come) of the people active in the company's centers in use, or in one of them, as they were that week
 * (PanelScope: hired by its end, in the center where they marked). How many are al día,
 * objetadas, sin confirmar and near the year's limits, the correction requests waiting and the centers with no zone;
 * then the people of one state, 25 at a time, searched by name, with their hours and the limits they broke (the
 * centers have their own page). Which days a person was away with vacations or a leave, never which of the two; whoever was
 * away and worked nothing, with no week opened, is «away», not waiting for an answer. What a
 * person disputed and RH's note once resolved; a person who left stays in view while their week is disputed. Never a
 * position, a coordinate or a device.
 */
final readonly class AttendancePages
{
    private const int PER_PAGE = 25; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** The tabs of the list: every person, each answer, whoever was away with nothing to answer, and the weeks at risk. */
    private const array VIEWS = ['all', 'pending', 'disputed', 'confirmed', 'away', 'at_risk']; // @pest-mutate-ignore: RemoveArrayItem

    /** The state of whoever was away with nothing marked and no week opened: nothing to answer. */
    private const string AWAY = 'away';

    public function __construct(private Roster $roster, private WorkCenters $workCenters, private SetupProgress $setup, private Absences $absences, private Timezones $timezones, private TodayAtWork $today) {}

    /**
     * @return array<string, mixed>
     */
    public function index(?WorkCenterSummary $center, string $week, string $view, string $search): array
    {
        // The week of the center asked for, in its zone; of the whole company, in the company's.
        $period = WeekPeriod::asked($week, $center === null ? $this->timezones->forTenant() : $this->timezones->forCenter($center->id));
        $panel = PanelScope::of($this->workCenters, $this->roster, $center, $period);
        $names = $panel->names;
        $scope = $center === null ? array_keys($names) : [$center->id];
        ['answers' => $answers, 'people' => $people, 'summaries' => $summaries, 'worked' => $worked, 'away' => $away, 'states' => $states, 'bases' => $bases] = $this->week($period, $panel, $scope);
        // The internal cap of each person's base center, today's also of a past week (criterio 2.3): it only warns.
        $overCap = TeamWeek::overInternalCaps($summaries, $bases);
        $atRisk = array_keys(array_filter($summaries, fn ($summary): bool => TeamWeek::atRisk($summary, LegalLimits::yearOfWeek($period->start()))));
        $zones = AttendanceZone::query()->toBase()->selectRaw('work_center_id, count(*) as total')->groupBy('work_center_id')->pluck('total', 'work_center_id')->all();
        // A center in the field needs no zone.
        $field = AttendanceCenterMode::fieldCenters();
        $view = in_array($view, self::VIEWS, true) ? $view : 'all';
        // What a person wrote and what RH answered is free text, and may be medical: only whoever manages it reads it.
        $manage = Gate::allows('manage-attendance');
        $page = $this->roster->page(new RosterQuery(employeeIds: match ($view) {
            'all' => $people,
            'at_risk' => $atRisk,
            default => array_keys($states, $view, true),
        }, search: $search), self::PER_PAGE);
        // The schedules of the page's people: without one in the week they are held to 8 h a day with no rest day. One query.
        $schedules = ScheduleTimeline::of(array_values(array_map(fn (RosterEntry $person): string => $person->id, $page->items())));

        return [
            'week' => [
                'start' => $period->start()->toDateString(),
                'end' => $period->end()->toDateString(),
                'over' => $period->isOver(),
                'previous' => $period->start()->subWeek()->toDateString(),
                'next' => $period->isOver() ? $period->start()->addWeek()->toDateString() : null,
            ],
            // What the last closed week still lacks, while the one shown is under way.
            'lastClosed' => $period->isOver() ? null : $this->lastClosed($period, $center),
            'center' => $center === null ? null : ['id' => $center->id, 'name' => $center->name],
            'filters' => ['q' => $search, 'status' => $view],
            'counts' => [
                'all' => count($people),
                ...array_combine(
                    array_map(fn (WeekStatus $status): string => $status->value, WeekStatus::cases()),
                    array_map(fn (WeekStatus $status): int => count(array_keys($states, $status->value, true)), WeekStatus::cases()),
                ),
                // Away with nothing to answer: apart, so the weeks confirmed are of whoever had one to answer.
                self::AWAY => count(array_keys($states, self::AWAY, true)),
                'at_risk' => count($atRisk),
            ],
            'pendingCorrections' => CorrectionDays::inTab(CorrectionStatus::Pending)->count(),
            // Marks made without a connection with flags or waiting over a week: a number, no person (criterio 5.4).
            'offlineNeedsReview' => OfflineMarkPages::needsReviewCount(),
            'centersWithoutZones' => count(array_diff($scope, array_keys($zones), array_keys($field))),
            'people' => $page->through(fn (RosterEntry $person): array => [
                'id' => $person->id,
                'name' => $person->name,
                'jobTitle' => $person->jobTitle,
                // The center of that week: where they marked, else today's.
                'center' => $names[$panel->centerOf[$person->id] ?? $person->workCenterId] ?? '—',
                'ordinaryMinutes' => $summaries[$person->id]->ordinaryMinutes ?? 0,
                'overtimeMinutes' => $summaries[$person->id]->overtimeMinutes ?? 0,
                // Apart: neither ordinary nor overtime (criterio 2.9), paid double (art. 73).
                'restDayMinutes' => $summaries[$person->id]->restDayMinutes ?? 0,
                'flags' => array_map(fn (OverLimit $flag): string => $flag->value, $summaries[$person->id]->flags ?? []),
                'status' => $states[$person->id] ?? WeekStatus::Pending->value,
                'atRisk' => in_array($person->id, $atRisk, true),
                'hasSchedule' => $schedules->on($person->id, $period->end()) !== null,
                'scheduleStartsOn' => $schedules->startsAfter($person->id, $period->end()),
                'days' => $this->ribbon($worked[$person->id] ?? [], $summaries[$person->id]->overtimeByDay ?? [], $period),
                'absentDays' => array_keys($away[$person->id] ?? []),
                'active' => $person->active,
                'dispute' => self::dispute($answers->get($person->id), $manage),
                // The hours of the internal cap their week went past; null under it or with none.
                'overInternalCap' => $overCap[$person->id] ?? null,
            ]),
            'hasCenters' => $names !== [],
            'setup' => $this->setup->of($names, $panel->byCenter),
            'hours' => [
                'ordinaryMinutes' => array_sum(array_map(fn (WeekSummary $summary): int => $summary->ordinaryMinutes, $summaries)),
                'overtimeMinutes' => array_sum(array_map(fn (WeekSummary $summary): int => $summary->overtimeMinutes, $summaries)),
                'restDayMinutes' => array_sum(array_map(fn (WeekSummary $summary): int => $summary->restDayMinutes, $summaries)),
            ],
            // Of everyone in scope: near the year's weekly cap of overtime, and over it.
            'overtimeCap' => TeamWeek::capCounts($summaries, LegalLimits::yearOfWeek($period->start())),
            // Of them, whose week went past the internal cap of their base center: a count, never a legal limit.
            'internalCapExceeded' => count(array_filter($overCap, fn (?int $cap): bool => $cap !== null)),
            // «Hoy», whatever week is shown: today's people of each center of the scope (not the week's), each in its own zone. Counts only.
            'today' => $this->today->of(array_intersect_key($panel->byCenter, array_flip($scope))),
            // Of them, who marked today on a visit at a center enabled for them (criterio 4.2): a count.
            'visitingToday' => $this->today->visiting(array_intersect_key($panel->byCenter, array_flip($scope))),
            'canManage' => $manage,
        ];
    }

    /**
     * A week of the people in scope, with whoever left and disputed it: their answers, their hours, the days away and where
     * each one stands. One calculation for the week shown and for the last closed one, so a count and its tab never differ.
     *
     * @param  list<string>  $scope  the centers in view
     * @return array{answers: Collection<string, WeeklyConfirmation>, people: list<string>, summaries: array<string, WeekSummary>, worked: array<string, list<int>>, away: array<string, array<int, string>>, states: array<string, string>, bases: array<string, string>}
     */
    private function week(WeekPeriod $period, PanelScope $panel, array $scope): array
    {
        // Every answer of the week in the company: a person who left keeps their disputed week in view until RH resolves it.
        $answers = WeeklyConfirmation::query()->where('week_start', $period->start()->toDateString())
            ->get(['id', 'employee_id', 'status', 'reason', 'resolution_note'])->keyBy('employee_id');
        $left = $this->leftWithDispute($answers, $panel->people, $scope);
        $people = [...$panel->people, ...array_keys($left)];
        [$summaries, $worked] = TeamWeek::withDays($people, $period);
        // The days each person was away with vacations or a leave: not days they missed. One query.
        $away = AbsentDays::of($this->absences->between($period->start(), $period->end(), $people), $period);
        $states = [];
        foreach ($people as $id) {
            // Whoever was away and worked nothing in a week that ended has no week to answer (none opens without marks).
            $idle = $period->isOver() && ! isset($answers[$id]) && isset($away[$id]) && array_sum($worked[$id] ?? []) === 0;
            $states[$id] = $idle ? self::AWAY : ($answers->get($id)->status->value ?? WeekStatus::Pending->value);
        }

        return ['answers' => $answers, 'people' => $people, 'summaries' => $summaries, 'worked' => $worked, 'away' => $away, 'states' => $states, 'bases' => [...$panel->baseOf, ...$left]];
    }

    /**
     * Of the week before the one under way: who has not confirmed it and who disputed it.
     *
     * @return array{start: string, end: string, pending: int, disputed: int}
     */
    private function lastClosed(WeekPeriod $current, ?WorkCenterSummary $center): array
    {
        $period = WeekPeriod::ofDate($current->start()->subWeek(), $current->timezone());
        $panel = PanelScope::of($this->workCenters, $this->roster, $center, $period);
        $states = $this->week($period, $panel, $center === null ? array_keys($panel->names) : [$center->id])['states'];

        return [
            'start' => $period->start()->toDateString(),
            'end' => $period->end()->toDateString(),
            'pending' => count(array_keys($states, WeekStatus::Pending->value, true)),
            'disputed' => count(array_keys($states, WeekStatus::Disputed->value, true)),
        ];
    }

    /**
     * The people who left whose week, in these centers, is disputed, with the center they had: one query when there are any,
     * none otherwise.
     *
     * @param  Collection<string, WeeklyConfirmation>  $answers  by employee id
     * @param  list<string>  $active  the people active in scope
     * @param  list<string>  $scope  the centers in view
     * @return array<string, string> their center by employee id
     */
    private function leftWithDispute(Collection $answers, array $active, array $scope): array
    {
        $disputed = array_values(array_diff($answers->where('status', WeekStatus::Disputed)->keys()->all(), $active));

        if ($disputed === []) {
            return [];
        }

        $left = [];

        foreach ($this->roster->findMany($disputed) as $person) {
            if (! $person->active && in_array($person->workCenterId, $scope, true)) {
                $left[$person->id] = $person->workCenterId;
            }
        }

        return $left;
    }

    /**
     * What the person disputed and, once RH resolved it, RH's note, both only for whoever manages attendance (a viewer
     * reads that the week was disputed); null for a week never disputed.
     *
     * @return array{id: string, reason: string|null, resolution: string|null}|null
     */
    private static function dispute(?WeeklyConfirmation $answer, bool $manage): ?array
    {
        return $answer?->reason === null ? null : ['id' => $answer->id, 'reason' => $manage ? $answer->reason : null, 'resolution' => $manage ? $answer->resolution_note : null];
    }

    /**
     * The centers in use, 25 at a time, and whether the policy asks for the QR on site or on breaks: what a center lacks
     * before its people can mark depends on it.
     *
     * @return array<string, mixed>
     */
    public function centersPage(): array
    {
        $panel = PanelScope::of($this->workCenters, $this->roster, null);
        $zones = AttendanceZone::query()->toBase()->selectRaw('work_center_id, count(*) as total')->groupBy('work_center_id')->pluck('total', 'work_center_id')->all();
        $policy = CompanyPolicy::current();

        return [
            'centers' => $this->centers($panel->byCenter, $zones, $policy, AttendanceCenterMode::query()->get()->keyBy('work_center_id')->all()),
            'requiresQr' => $policy->require_qr_onsite || $policy->require_qr_breaks,
        ];
    }

    /**
     * The road to the first mark of the whole company, whatever center the overview is narrowed to.
     *
     * @return array<string, mixed>
     */
    public function setup(): array
    {
        $panel = PanelScope::of($this->workCenters, $this->roster, null);

        return ['setup' => $this->setup->of($panel->names, $panel->byCenter), 'canManage' => Gate::allows('manage-attendance')];
    }

    /**
     * The seven days of a person's week for the ribbon: the minutes worked and, of them, the overtime.
     *
     * @param  list<int>  $worked  minutes worked each day, Monday to Sunday
     * @param  array<string, int>  $overtimeByDay  overtime minutes by date (Y-m-d)
     * @return list<array{worked: int, overtime: int}>
     */
    private function ribbon(array $worked, array $overtimeByDay, WeekPeriod $period): array
    {
        return array_map(fn (int $offset): array => [
            'worked' => $worked[$offset] ?? 0,
            'overtime' => $overtimeByDay[$period->start()->addDays($offset)->toDateString()] ?? 0,
        ], range(0, 6));
    }

    /**
     * A center of the registro: its active people and its zones by name, 25 at a time. Where each zone is (its center) only
     * for whoever may change it: a viewer reads its name and its radius.
     *
     * @return array<string, mixed>
     */
    public function center(WorkCenterSummary $center): array
    {
        $manage = Gate::allows('manage-attendance');
        $row = AttendanceCenterMode::query()->where('work_center_id', $center->id)->first();
        $company = CompanyPolicy::current();
        $policy = CenterPolicy::merge($company, $row);
        $timezone = $this->timezones->forCenter($center->id);

        return [
            'center' => ['id' => $center->id, 'name' => $center->name, 'mainActivity' => $center->mainActivity],
            // The zone its days, shifts and lateness are measured in, always in view (design of time zones, §3.2).
            'timezone' => ['value' => $timezone, 'label' => $this->timezones->label($timezone)],
            'mode' => $row?->mode === CenterMode::Field ? 'field' : 'company',
            // Where the map of a new zone opens; only whoever may add one needs it.
            'centerAddress' => $manage ? $this->workCenters->profile($center->id)?->address : null,
            'qrSeconds' => config()->integer('attendance.qr.window_seconds'),
            'requiresQr' => $policy->require_qr_onsite || $policy->require_qr_breaks,
            'tolerance' => $policy->max_accuracy_m,
            'screens' => KioskDevice::query()->where('work_center_id', $center->id)->whereNotNull('last_seen_at')->whereNull('revoked_at')->count(),
            'people' => count($this->roster->activeIdsIn($center->id)),
            'zones' => AttendanceZone::query()->where('work_center_id', $center->id)->orderBy('name')->orderBy('id')
                ->paginate(self::PER_PAGE, pageName: 'zones')->withQueryString()
                ->through(fn (AttendanceZone $zone): array => [
                    'id' => $zone->id,
                    'name' => $zone->name,
                    'radius' => $zone->radius_m,
                    ...($manage ? ['latitude' => $zone->latitude, 'longitude' => $zone->longitude] : []),
                ]),
            'kiosks' => $this->kiosks($center->id, $timezone),
            'visitors' => $this->visitors($center->id, $timezone),
            // «Cómo marcan aquí» (criterio 4.1): each rule its own (null inherits) beside the company's, and whether they apply.
            'rules' => [
                'allowed' => $company->centers_may_override,
                'items' => [
                    ['key' => 'out_of_zone', 'own' => $row?->out_of_zone?->value, 'company' => $company->out_of_zone->value],
                    ['key' => 'require_qr_onsite', 'own' => $row?->require_qr_onsite, 'company' => $company->require_qr_onsite],
                    ['key' => 'require_qr_breaks', 'own' => $row?->require_qr_breaks, 'company' => $company->require_qr_breaks],
                ],
            ],
            // Its tolerance and overtime rules (criterio 4.1), that apply also in the field: a center's cap 0 is none, the
            // company's null is none; the legal cap of the year is the most a center's may be.
            'timeRules' => [
                'legalOvertimeCapHours' => LegalLimits::currentWeeklyOvertimeCapHours($this->timezones),
                'items' => [
                    ['key' => 'late_tolerance_minutes', 'own' => $row?->late_tolerance_minutes, 'company' => $company->late_tolerance_minutes],
                    ['key' => 'overtime_requires_authorization', 'own' => $row?->overtime_requires_authorization, 'company' => $company->overtime_requires_authorization],
                    ['key' => 'internal_overtime_cap_hours', 'own' => $row?->internal_overtime_cap_hours, 'company' => $company->internal_overtime_cap_hours],
                ],
            ],
            'canManage' => $manage,
        ];
    }

    /**
     * «Hoy de visita» of a center (criterio 4.2): how many active people of other centers may also mark here, and who marked
     * here today on a visit, 25 at a time, the first in first: their own center and since when, at this center's hour.
     *
     * @return array{enabled: int, today: LengthAwarePaginator<int, array{id: string, name: string, center: string, since: string}>}
     */
    private function visitors(string $centerId, string $zone): array
    {
        $enabled = array_values(array_map(fn (AttendancePersonCenter $row): string => $row->employee_id, AttendancePersonCenter::query()->where('work_center_id', $centerId)->get(['employee_id'])->all()));
        $page = AttendanceMark::query()->where('visit_center_id', $centerId)
            ->where('marked_at', '>=', CarbonImmutable::now($zone)->startOfDay()->utc())
            // Its first mark of today, read as a mark's time.
            ->selectRaw('employee_id, min(marked_at) as marked_at')->groupBy('employee_id')
            ->orderByRaw('min(marked_at)')->orderBy('employee_id')
            ->paginate(self::PER_PAGE, pageName: 'visitors')->withQueryString();
        $ids = array_values(array_map(fn (AttendanceMark $row): string => $row->employee_id, $page->items()));
        $people = $ids === [] ? [] : $this->roster->findMany($ids);
        $centers = $ids === [] ? [] : array_column(array_map(fn (WorkCenterSummary $center): array => [$center->id, $center->name], $this->workCenters->all()), 1, 0);

        return [
            'enabled' => $enabled === [] ? 0 : count($this->roster->activeAmong($enabled)),
            'today' => $page->through(fn (AttendanceMark $row): array => [
                'id' => $row->employee_id,
                'name' => $people[$row->employee_id]->name ?? '—',
                'center' => $centers[$people[$row->employee_id]->workCenterId ?? ''] ?? '—',
                'since' => $row->marked_at?->setTimezone($zone)->format('H:i') ?? '—',
            ]),
        ];
    }

    /**
     * A center's QR screens, with their names and whether they take marks with a badge and a PIN, the ones not revoked first, newest first: «issued» until one shows the code (a screen opened but
     * never seen may have been opened by a link preview), «active» once seen, «revoked». Local times; never a token.
     *
     * @return LengthAwarePaginator<int, array{id: string, name: string, state: string, issuedAt: string, lastSeenAt: string|null, revokedAt: string|null, mayPunch: bool}>
     */
    private function kiosks(string $centerId, string $zone): LengthAwarePaginator
    {
        $local = fn (?CarbonImmutable $at): ?string => $at?->setTimezone($zone)->format('Y-m-d H:i');

        return KioskDevice::query()->where('work_center_id', $centerId)
            ->orderByRaw('revoked_at is not null')->orderByDesc('created_at')->orderBy('id')
            ->paginate(self::PER_PAGE, ['id', 'name', 'created_at', 'last_seen_at', 'revoked_at', 'may_punch'], 'kiosks')->withQueryString()
            ->through(fn (KioskDevice $kiosk): array => [
                'id' => $kiosk->id,
                'name' => $kiosk->name,
                'state' => match (true) { // @pest-mutate-ignore: TrueToFalse
                    $kiosk->revoked_at !== null => 'revoked',
                    $kiosk->last_seen_at !== null => 'active',
                    default => 'issued',
                },
                'issuedAt' => $kiosk->created_at->setTimezone($zone)->format('Y-m-d H:i'),
                'lastSeenAt' => $local($kiosk->last_seen_at),
                'revokedAt' => $local($kiosk->revoked_at),
                // «Permitir marcar aquí con gafete y PIN» (criterio 4.2).
                'mayPunch' => $kiosk->may_punch,
            ]);
    }

    /**
     * The centers in use, 25 at a time: their active people, their zones, the screens that show their code and how they mark.
     *
     * @param  array<string, list<string>>  $byCenter
     * @param  array<array-key, mixed>  $zones
     * @param  array<array-key, AttendanceCenterMode>  $modes  how each center marks and the rules it keeps, by center id
     * @return LengthAwarePaginator<int, array{id: string, name: string, people: int, zones: int, screens: int, mode: string, requiresQr: bool, ownRules: int}>
     */
    private function centers(array $byCenter, array $zones, AttendancePolicy $company, array $modes): LengthAwarePaginator
    {
        $page = $this->workCenters->activePage(self::PER_PAGE, 'centers');
        $ids = array_map(fn (WorkCenterSummary $summary): string => $summary->id, $page->items());
        $screens = KioskDevice::query()->toBase()->whereIn('work_center_id', $ids)->whereNotNull('last_seen_at')->whereNull('revoked_at')
            ->selectRaw('work_center_id, count(*) as total')->groupBy('work_center_id')->pluck('total', 'work_center_id')->all();

        return $page->through(function (WorkCenterSummary $summary) use ($byCenter, $zones, $screens, $company, $modes): array {
            $row = $modes[$summary->id] ?? null;
            $policy = CenterPolicy::merge($company, $row);

            return [
                'id' => $summary->id,
                'name' => $summary->name,
                'people' => count($byCenter[$summary->id] ?? []),
                'zones' => is_int($zones[$summary->id] ?? null) ? $zones[$summary->id] : 0,
                'screens' => is_int($screens[$summary->id] ?? null) ? $screens[$summary->id] : 0,
                'mode' => $row?->mode === CenterMode::Field ? 'field' : 'company',
                // By its rules (criterio 4.1): its own over the company's, while the company lets them apply.
                'requiresQr' => $policy->require_qr_onsite || $policy->require_qr_breaks,
                'ownRules' => CenterPolicy::ownCount($company, $row),
            ];
        });
    }
}
