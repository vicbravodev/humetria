<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Actions\BuildAuthorityReport;
use App\Modules\Attendance\Data\AuthorityRow;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\ReviewFlag;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceOfflineMark;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Organization\Data\RosterQuery;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Carbon\CarbonImmutable;

/**
 * What the report's page sends to the browser: the center and the period asked for (the last week that ended by default),
 * its figures over every person-day (the days away with vacations or leave apart, and one with no mark only there), and the
 * people with days in it, 25 at a time, searched by name, each with their days.
 * A period too long for the screen gets only the link to its CSV and how long it is. Never a position, a coordinate or a
 * device.
 */
final readonly class ReportPages
{
    private const int PER_PAGE = 25; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** The flags of a day that only inform: they never count the person among those with warnings. */
    private const array INFORMATIVE = [
        BuildAuthorityReport::IN_PROGRESS, BuildAuthorityReport::FIELD, BuildAuthorityReport::VERIFIED,
        BuildAuthorityReport::SUNDAY_WORKED, BuildAuthorityReport::HOLIDAY_WORKED, BuildAuthorityReport::KIOSK,
        BuildAuthorityReport::CONFIRMED_WITH_BADGE, BuildAuthorityReport::DISPUTED_WITH_BADGE, BuildAuthorityReport::ACCEPTED_WITH_BADGE,
        BuildAuthorityReport::RETURNED,
    ];
    // «De visita en <centro>» (BuildAuthorityReport::VISIT) only informs too, whatever the center: told by its start below.

    public function __construct(private BuildAuthorityReport $report, private Roster $roster, private Timezones $timezones, private WorkCenters $workCenters) {}

    /**
     * The period of the page when none was asked for: the last week that ended in the zone given (the center's).
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public static function lastWeek(string $timezone): array
    {
        $week = WeekPeriod::ofDate(WeekPeriod::containing(CarbonImmutable::now(), $timezone)->start()->subWeek(), $timezone);

        return [$week->start(), $week->end()->startOfDay()];
    }

    /**
     * The periods RH asks for most, in the zone given (the center's): this week up to today, the last week that ended and the
     * last calendar month.
     *
     * @return list<array{key: string, label: string, from: string, to: string}>
     */
    public static function presets(string $timezone): array
    {
        $today = CarbonImmutable::now($timezone)->startOfDay();
        [$weekFrom, $weekTo] = self::lastWeek($timezone);
        $month = $today->startOfMonth()->subMonthNoOverflow();

        return [
            ['key' => 'this-week', 'label' => 'Esta semana', 'from' => WeekPeriod::containing($today, $timezone)->start()->toDateString(), 'to' => $today->toDateString()],
            ['key' => 'last-week', 'label' => 'Semana pasada', 'from' => $weekFrom->toDateString(), 'to' => $weekTo->toDateString()],
            ['key' => 'last-month', 'label' => 'Último mes', 'from' => $month->toDateString(), 'to' => $month->endOfMonth()->toDateString()],
        ];
    }

    /**
     * @param  int|null  $longPeriod  the days of a period too long for the screen; null to show it
     * @return array<string, mixed>
     */
    public function show(string $slug, ?WorkCenterSummary $center, CarbonImmutable $from, CarbonImmutable $to, string $search, ?int $longPeriod = null, string $show = 'all'): array
    {
        $timezone = $center === null ? $this->timezones->forTenant() : $this->timezones->forCenter($center->id);
        $page = [
            'center' => $center === null ? null : ['id' => $center->id, 'name' => $center->name],
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            // The days of the report are the center's, in its zone, named with its offset.
            'timezone' => ['value' => $timezone, 'label' => $this->timezones->label($timezone)],
            'presets' => self::presets($timezone),
            'limits' => ['screenDays' => config()->integer('attendance.report.page_max_days'), 'exportDays' => config()->integer('attendance.report.export_max_days')],
            'filters' => ['q' => $search, 'show' => $show],
            'summary' => null,
            'people' => null,
            'generatedAt' => null,
            'exportUrl' => null,
            'jsonUrl' => null,
            // Where the PDF is asked for: only a period that fits on screen (Séptima V).
            'pdfUrl' => null,
            'printUrl' => null,
            'longPeriod' => null,
        ];

        if ($center !== null && $longPeriod !== null) {
            return [...$page, 'longPeriod' => ['days' => $longPeriod, 'maxOnScreen' => config()->integer('attendance.report.page_max_days')], 'exportUrl' => self::exportUrl($slug, $center, $from, $to), 'jsonUrl' => self::downloadUrl('json', $slug, $center, $from, $to)];
        }

        return $center === null ? $page : [...$page, ...$this->report($slug, $center, $from, $to, $search, $show)];
    }

    /**
     * The person-days a page built by show() counts: 0 before a center is chosen.
     *
     * @param  array<string, mixed>  $page
     */
    public function days(array $page): int
    {
        $summary = $page['summary'] ?? null;

        return is_array($summary) && is_int($summary['days'] ?? null) ? $summary['days'] : 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function report(string $slug, WorkCenterSummary $center, CarbonImmutable $from, CarbonImmutable $to, string $search, string $show): array
    {
        $ids = $this->report->people($center->id, $from, $to);
        $totals = ['days' => 0, 'workedMinutes' => 0, 'confirmed' => 0, 'withCorrections' => 0, 'unconfirmed' => 0, 'ordinary' => 0, 'overtime' => 0, 'overTwelve' => 0, 'withoutEnd' => 0, 'toVerify' => 0, 'vacation' => 0, 'leave' => 0];
        $flagged = [];
        $unconfirmed = [];
        $present = [];

        // ponytail: every person-day of the period is computed for the figures, a chunk of people at a time, and only the
        // figures are kept (never a day); a year of a center of thousands takes seconds. The days of the 25 listed are
        // computed again below. Keep daily totals if RH opens such reports often.
        foreach ($this->report->rowsOf($ids, $center->id, $from, $to) as $row) {
            $present[$row->employeeId] = true;
            // Every day away counts as such, worked or not; one with nothing marked nor corrected is only that.
            if ($row->absence !== null) {
                $totals[$row->absence]++;
            }

            if ($row->marks === [] && $row->corrections === []) {
                continue;
            }

            $totals['days']++;
            $totals['workedMinutes'] += $row->workedMinutes;
            $totals['ordinary'] += $row->ordinaryMinutes;
            $totals['overtime'] += $row->doubleMinutes + $row->tripleMinutes;
            $totals['confirmed'] += $row->confirmation === 'confirmado' ? 1 : 0;
            $totals['withCorrections'] += $row->corrections === [] ? 0 : 1;
            $totals['unconfirmed'] += $row->confirmation === 'sin confirmar' ? 1 : 0;
            $totals['overTwelve'] += $row->workedMinutes > LegalLimits::DAY_TOTAL_MAX ? 1 : 0;
            $totals['withoutEnd'] += in_array(BuildAuthorityReport::MISSING_END, $row->flags, true) ? 1 : 0;

            $totals['toVerify'] += in_array(BuildAuthorityReport::TO_VERIFY, $row->flags, true) ? 1 : 0;

            // A day still going, one marked in the field, one marked without a connection (it carries the key that signed it), one
            // RH verified and a Sunday or a holiday worked (for RH to pay) only inform: what waits for RH's review does mark the person.
            if (array_filter($row->flags, fn (string $flag): bool => ! in_array($flag, self::INFORMATIVE, true) && ! str_starts_with($flag, BuildAuthorityReport::OFFLINE) && ! str_starts_with($flag, BuildAuthorityReport::VISIT)) !== []) {
                $flagged[$row->employeeId] = true;
            }
            if ($row->confirmation === 'sin confirmar') {
                $unconfirmed[$row->employeeId] = true;
            }
        }

        // A person read for a start a day beyond the period (it may be a shift of its edge) who has no day in it is not of it.
        $ids = array_values(array_filter($ids, fn (string $id): bool => isset($present[$id])));
        $listed = match ($show) {
            'flagged' => array_values(array_filter($ids, fn (string $id): bool => isset($flagged[$id]))),
            'unconfirmed' => array_values(array_filter($ids, fn (string $id): bool => isset($unconfirmed[$id]))),
            default => $ids,
        };
        $people = $this->roster->page(new RosterQuery(employeeIds: $listed, search: $search), self::PER_PAGE);
        $days = $this->daysOf(array_values(array_map(fn (RosterEntry $person): string => $person->id, $people->items())), $center->id, $from, $to);

        $now = CarbonImmutable::now();

        return [
            'summary' => [
                'people' => count($ids),
                'days' => $totals['days'],
                'workedMinutes' => $totals['workedMinutes'],
                'confirmedPercent' => $totals['days'] === 0 ? 0 : intdiv($totals['confirmed'] * 100 + intdiv($totals['days'], 2), $totals['days']),
                'withCorrections' => $totals['withCorrections'],
                'unconfirmed' => $totals['unconfirmed'],
                'confirmedDays' => $totals['confirmed'],
                'ordinaryMinutes' => $totals['ordinary'],
                'overtimeMinutes' => $totals['overtime'],
                'overTwelveDays' => $totals['overTwelve'],
                'withoutEndDays' => $totals['withoutEnd'],
                'flaggedPeople' => count($flagged),
                'unconfirmedPeople' => count($unconfirmed),
                'toVerify' => $totals['toVerify'],
                'vacationDays' => $totals['vacation'],
                'leaveDays' => $totals['leave'],
            ],
            'people' => $people->through(fn (RosterEntry $person): array => [
                'printUrl' => self::printUrl($slug, $center, $from, $to, $person->id),
                'id' => $person->id,
                'name' => $person->name,
                'jobTitle' => $person->jobTitle,
                // Who left can no longer ask for a correction: only RH closes their days (ASI-M6).
                'active' => $person->active,
                'days' => $days[$person->id] ?? [],
            ]),
            'generatedAt' => [
                'utc' => $now->utc()->format('Y-m-d H:i'),
                'local' => $now->setTimezone($this->timezones->forCenter($center->id))->format('Y-m-d H:i'),
            ],
            'exportUrl' => self::exportUrl($slug, $center, $from, $to),
            'jsonUrl' => self::downloadUrl('json', $slug, $center, $from, $to),
            'pdfUrl' => self::downloadUrl('pdf', $slug, $center, $from, $to),
            'printUrl' => self::printUrl($slug, $center, $from, $to),
        ];
    }

    /**
     * The days of these people, by person: the second pass, for the page only.
     *
     * @param  list<string>  $ids
     * @return array<string, list<array<string, mixed>>>
     */
    private function daysOf(array $ids, string $centerId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $ids === [] ? [] : $this->report->rowsOf($ids, $centerId, $from, $to)->all();
        $evidence = $this->evidence(array_merge([], ...array_map(fn (AuthorityRow $row): array => array_column($row->marks, 'id'), $rows)));
        $days = [];

        foreach ($rows as $row) {
            $days[$row->employeeId][] = self::day($row, $evidence);
        }

        return $days;
    }

    /**
     * How each of these marks was taken, by its id, for la línea del día and the day's evidence: online, without a connection
     * or corrected (as the printed sheet draws it), whether it read the code and where it fell against the zones, as
     * MarkEvidence says them (a position never taken or already erased is neither missing nor out of a zone), and the center it
     * visited, only on a visit (criterio 6.1). Never its point, its meters nor its zone. One query, none without marks; the centers only with a visit.
     *
     * @param  list<string>  $markIds
     * @return array<string, array{kind: string, qr: string|null, location: string|null, visit?: string}>
     */
    private function evidence(array $markIds): array
    {
        $evidence = [];
        $marks = $markIds === [] ? [] : AttendanceMark::query()->whereIn('id', $markIds)
            ->select(['id', 'method', 'zone_id', 'distance_m', 'latitude', 'away_center_id', 'visit_center_id', 'created_at'])
            // Whether its delivery without a connection was flagged with no position (criterio 3.3.1), in the same query.
            ->selectSub(AttendanceOfflineMark::query()->selectRaw('1')->whereColumn('mark_id', 'attendance_marks.id')->whereJsonContains('review_flags', ReviewFlag::NoPosition->value)->limit(1), 'position_missing')
            ->get()->all();
        $forgottenBy = MarkEvidence::forgottenBy($marks);
        $names = array_any($marks, fn (AttendanceMark $mark): bool => $mark->visit_center_id !== null)
            ? array_column(array_map(fn (WorkCenterSummary $center): array => [$center->id, $center->name], $this->workCenters->all()), 1, 0)
            : [];

        foreach ($marks as $mark) {
            $corrected = $mark->method === MarkMethod::Correction;
            $offline = in_array($mark->method, [MarkMethod::OfflineQr, MarkMethod::OfflineDeclared], true);
            $visit = $names[$mark->visit_center_id ?? ''] ?? null;
            $evidence[$mark->id] = [
                ...$visit === null ? [] : ['visit' => $visit],
                'kind' => match ($mark->method) {
                    MarkMethod::Correction => 'correction',
                    MarkMethod::OfflineQr, MarkMethod::OfflineDeclared => 'offline',
                    default => 'online',
                },
                'qr' => $corrected ? null : MarkEvidence::qr($mark->method),
                'location' => $corrected ? null : MarkEvidence::location($mark, $forgottenBy, $offline && $mark->getAttribute('position_missing') === null),
            ];
        }

        return $evidence;
    }

    private static function printUrl(string $slug, WorkCenterSummary $center, CarbonImmutable $from, CarbonImmutable $to, ?string $person = null): string
    {
        return route('tenant.attendance.report.print', [$slug, 'center' => $center->id, 'from' => $from->toDateString(), 'to' => $to->toDateString(), ...($person === null ? [] : ['person' => $person])]);
    }

    private static function exportUrl(string $slug, WorkCenterSummary $center, CarbonImmutable $from, CarbonImmutable $to): string
    {
        return self::downloadUrl('export', $slug, $center, $from, $to);
    }

    /** @param  'export'|'json'|'pdf'  $route */
    private static function downloadUrl(string $route, string $slug, WorkCenterSummary $center, CarbonImmutable $from, CarbonImmutable $to): string
    {
        return route("tenant.attendance.report.{$route}", [$slug, 'center' => $center->id, 'from' => $from->toDateString(), 'to' => $to->toDateString()]);
    }

    /**
     * @param  array<string, array{kind: string, qr: string|null, location: string|null, visit?: string}>  $evidence  by mark id: see evidence()
     * @return array<string, mixed>
     */
    private static function day(AuthorityRow $row, array $evidence): array
    {
        return [
            'date' => $row->localDate,
            'start' => $row->start,
            'end' => $row->end,
            'endDate' => $row->endDate,
            'breakMinutes' => $row->breakMinutes,
            'workedMinutes' => $row->workedMinutes,
            'ordinaryMinutes' => $row->ordinaryMinutes,
            'doubleMinutes' => $row->doubleMinutes,
            'tripleMinutes' => $row->tripleMinutes,
            'restDayMinutes' => $row->restDayMinutes,
            'evidence' => $row->evidence,
            'corrections' => $row->changes,
            'confirmation' => $row->confirmation,
            'flags' => $row->flags,
            'lateMinutes' => $row->lateMinutes,
            'timezone' => $row->timezone,
            'absence' => $row->absence,
            'marks' => array_map(fn (array $mark): array => [...$mark, ...$evidence[$mark['id']] ?? []], $row->marks),
            'reviews' => $row->reviews,
            // Where its overtime stands, only when the base center asks to authorize it (criterio 2.10): informs, never warns.
            'overtimeApproval' => $row->overtimeApproval,
        ];
    }
}
