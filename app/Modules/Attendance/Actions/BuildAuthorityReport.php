<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Modules\Attendance\Data\AuthorityRow;
use App\Modules\Attendance\Data\CorrectionNote;
use App\Modules\Attendance\Data\DayHours;
use App\Modules\Attendance\Data\WeekSummary;
use App\Modules\Attendance\Enums\EvidenceLevel;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\OverLimit;
use App\Modules\Attendance\Enums\ReviewDecision;
use App\Modules\Attendance\Enums\ShiftType;
use App\Modules\Attendance\Enums\SignerType;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\AgreementStatus;
use App\Modules\Attendance\Support\BaseRules;
use App\Modules\Attendance\Support\CorrectionHistory;
use App\Modules\Attendance\Support\EffectiveMarks;
use App\Modules\Attendance\Support\HoursCalculator;
use App\Modules\Attendance\Support\LegalLimits;
use App\Modules\Attendance\Support\OfflineOrigins;
use App\Modules\Attendance\Support\OvertimeStates;
use App\Modules\Attendance\Support\OvertimeWeeks;
use App\Modules\Attendance\Support\ScheduleTimeline;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Attendance\Support\WorkedDay;
use App\Modules\Leave\Contracts\Absences;
use App\Modules\Leave\Data\AbsenceData;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Organization\Data\RosterQuery;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\LazyCollection;
use LogicException;

/**
 * The report for the authority (LFT art. 132-XXXIV, criterio 6.1): every day of every person in one work center over a
 * period of local dates, both included. A day belongs to the local date of its start and to the center of its start, so a
 * person who moved appears in each center only for the days started there; deactivated people with days are in it. Only
 * days with a mark, and the days away with approved vacations or leave (decisión del dueño, 2026-12-01): a scheduled day
 * with neither does not appear. A day away with no mark is one row per date, in the center the person belongs to, with no
 * hours, evidence nor flags, and the answer of its week only when it has one. The hours are split as «Mi semana» splits them, week by
 * week from its Monday even when the period starts later; the week's double-pay cap goes to its earliest overtime, day
 * by day, and the rest is triple.
 *
 * A day of approved vacations or leave (Vacaciones) says which of the two, never the type of the leave (C-22), has no
 * lateness (criterio 2.6) and, when the person marked in it, a flag: vacations worked are RH's to notice (art. 81).
 *
 * A day with a mark made without a connection says so (criterio 6.1), with the key that signed it, even after RH corrected
 * it (the root of its chain of corrections says); says it still waits for RH's review, or that RH verified it, and which
 * member of RH reviewed it and when (owner's decision, 2026-11-24): never their note.
 *
 * Streamed: the people go in chunks, each read in the same nine queries (marks in two, what was corrected, the origin of the
 * marks, schedules, answers, absences, and the roster's two), so memory holds one chunk; and, only when a day of the chunk
 * has overtime to decide, the base centers' rules (unless already read for the lateness) and, when one asks to authorize
 * it, the decisions in one more (criterio 2.10). Who is in the report is read once,
 * before the chunks: who started a day in the center, and who of the company was away in the period; and, once for all the
 * chunks, the company's holidays and who accepted the agreement with a badge and a PIN at the center's tablet (criterio
 * 6.1: every day of theirs says so, never the badge).
 */
final readonly class BuildAuthorityReport
{
    /** The flag of a day that started and never ended; the page counts them. */
    public const string MISSING_END = 'Sin marca de fin';

    /** A day with a mark taken in a field center. */
    public const string FIELD = 'Marcó en campo';

    /** A day with a mark taken at a center enabled for the person, followed by its name (criterio 6.1): information, not a warning. */
    public const string VISIT = 'De visita en ';

    /** The flag of today's day with its start and no end yet: information, not a warning. */
    public const string IN_PROGRESS = 'En curso';

    /** A day the person marked while away with approved vacations or leave. */
    public const string MARKED_WHILE_AWAY = 'Marcó durante una ausencia';

    /** A day worked on a holiday of the company (art. 74 and its own): paid double besides the salary (art. 75). */
    public const string HOLIDAY_WORKED = 'Trabajó en día festivo (art. 75)';

    /** A Sunday worked, rest day or not: its prima dominical of at least 25 % (art. 71, criterio 2.5). */
    public const string SUNDAY_WORKED = 'Trabajó en domingo (prima dominical, art. 71)';

    /** A day with a mark taken at the center's tablet with a badge and a PIN (criterio 4.2): information, not a warning. */
    public const string KIOSK = 'Marcó en la tableta del centro';

    /** A day of a week the person confirmed at the center's tablet, signed with their badge and PIN (criterio 6.1). */
    public const string CONFIRMED_WITH_BADGE = 'Semana confirmada con gafete y PIN';

    /** A day of a week the person disputed at the center's tablet, signed with their badge and PIN (criterio 6.1). */
    public const string DISPUTED_WITH_BADGE = 'Semana objetada con gafete y PIN';

    /** A day of a person who accepted the current agreement at the center's tablet, signed with their badge and PIN (criterio 6.1). */
    public const string ACCEPTED_WITH_BADGE = 'Acuerdo aceptado con gafete y PIN en la tableta del centro';

    /**
     * A day with a start after a day closed with its end (criterio 5.2), told from the marks in effect, at the tablet and
     * without a connection too: information, not a warning, and never what the person wrote.
     */
    public const string RETURNED = 'Regresó a trabajar';

    /** A day with a mark made without a connection, or one RH corrected that was; the key that signed it goes after. */
    public const string OFFLINE = 'Marcó sin conexión';

    /** A day with a mark made without a connection that RH has not reviewed. */
    public const string TO_VERIFY = 'Con marcas sin conexión por verificar';

    /** A day with a mark made without a connection whose review in force is «verified». */
    public const string VERIFIED = 'Marca sin conexión verificada por RH';

    /** Where a day's overtime stands, in words (criterio 2.10): information, not a warning, and never RH's reason. */
    public const array OVERTIME_APPROVALS = [
        'authorized' => 'Extra autorizado', // @pest-mutate-ignore: RemoveArrayItem
        'not_authorized' => 'Extra no autorizado', // @pest-mutate-ignore: RemoveArrayItem
        'pending' => 'Extra por autorizar', // @pest-mutate-ignore: RemoveArrayItem
    ];

    private const array SIGNED_WITH = [
        SignerType::Passkey->value => 'firmó con su llave de acceso', // @pest-mutate-ignore: RemoveArrayItem
        SignerType::DeviceKey->value => 'con la llave del dispositivo', // @pest-mutate-ignore: RemoveArrayItem
        SignerType::AppKey->value => 'con la llave de la app en su teléfono', // @pest-mutate-ignore: RemoveArrayItem
    ];

    /** At most the people of attendance.report.chunk_size per chunk, and at most this many person-weeks of marks held at once: a long period takes fewer people per chunk. */
    private const int PERSON_WEEKS = 1000; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const array EVIDENCE = [
        EvidenceLevel::Strong->value => 'Fuerte', // @pest-mutate-ignore: RemoveArrayItem
        EvidenceLevel::Medium->value => 'Media', // @pest-mutate-ignore: RemoveArrayItem
        EvidenceLevel::Basic->value => 'Básica', // @pest-mutate-ignore: RemoveArrayItem
        EvidenceLevel::Corrected->value => 'Corregida', // @pest-mutate-ignore: RemoveArrayItem
    ];

    /** From the strongest evidence to the weakest. */
    private const array RANK = [
        EvidenceLevel::Strong->value => 0, // @pest-mutate-ignore: IncrementInteger,RemoveArrayItem
        EvidenceLevel::Medium->value => 1, // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem
        EvidenceLevel::Basic->value => 2, // @pest-mutate-ignore: DecrementInteger,RemoveArrayItem
        EvidenceLevel::Corrected->value => 3, // @pest-mutate-ignore: RemoveArrayItem
    ];

    /** Said of a reviewer who is no longer a member of the company. */
    public const string REVIEWER_GONE = 'Persona de RH (ya no tiene acceso)';

    public function __construct(private Roster $roster, private Timezones $timezones, private Absences $absences, private Members $members, private WorkCenters $workCenters, private AgreementStatus $agreements, private IdentityDocuments $identity) {}

    /**
     * How each of these marks was made, by its id: online, offline or correction. For the line of the day on paper.
     *
     * @param  list<string>  $markIds
     * @return array<string, string>
     */
    public function markKinds(array $markIds): array
    {
        $kinds = [];

        foreach (array_chunk($markIds, 1000) as $chunk) {
            foreach (AttendanceMark::query()->whereIn('id', $chunk)->get(['id', 'method']) as $mark) {
                $kinds[$mark->id] = match ($mark->method) {
                    MarkMethod::Correction => 'correction',
                    MarkMethod::OfflineQr, MarkMethod::OfflineDeclared => 'offline',
                    default => 'online',
                };
            }
        }

        return $kinds;
    }

    /**
     * The document for the authority: every row with the person's CURP.
     *
     * @return LazyCollection<int, AuthorityRow> by person (by name) and date
     */
    public function handle(string $workCenterId, CarbonImmutable $from, CarbonImmutable $to): LazyCollection
    {
        return $this->rowsOf($this->people($workCenterId, $from, $to), $workCenterId, $from, $to, identified: true);
    }

    /**
     * The people with a day started in the center in the period, or of the center and away in it, by name: three queries
     * (the starts of this module's table, everyone of the company in order and their absences), a fourth for the center of
     * whoever was away with no start.
     *
     * @return list<string>
     */
    public function people(string $workCenterId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $ids = AttendanceMark::query()
            ->where('work_center_id', $workCenterId)
            ->where('type', MarkType::Start)
            // Two days wider on each side for the index, then the date each start had in its own zone, a day wider too: a start
            // may belong to the shift of the day before or after its date (EffectiveMarks::dayOf); the rows keep the period.
            ->where('marked_at', '>=', CarbonImmutable::parse($from->toDateString(), 'UTC')->subDays(2))
            ->where('marked_at', '<', CarbonImmutable::parse($to->toDateString(), 'UTC')->addDays(3))
            ->whereRaw('(marked_at at time zone timezone)::date between ?::date and ?::date', [$from->subDay()->toDateString(), $to->addDay()->toDateString()])
            // A start corrected to another time counts at that time; a voided one still brings its person, with the void.
            ->whereNotExists(fn (QueryBuilder $query) => $query->from('attendance_marks', 'corrections')
                ->whereColumn('corrections.tenant_id', 'attendance_marks.tenant_id')
                ->whereColumn('corrections.corrects_mark_id', 'attendance_marks.id')
                ->whereNotNull('corrections.marked_at'))
            ->distinct()
            ->pluck('employee_id')
            ->all();
        $ids = array_values(array_filter($ids, is_string(...)));
        // Whoever of the center was away in the period (a day away is a row too, decisión del dueño 2026-12-01): everyone of the
        // company is asked, who left included, and each absent person goes to the center they belong to.
        $everyone = $this->roster->matchingIds(new RosterQuery);
        $away = array_values(array_diff(array_map(fn (AbsenceData $absence): string => $absence->employeeId, $this->absences->between($from, $to, $everyone)), $ids));
        $awayHere = $away === [] ? [] : array_filter($this->roster->findMany($away), fn (RosterEntry $person): bool => $person->workCenterId === $workCenterId);
        $wanted = array_flip([...$ids, ...array_keys($awayHere)]);

        return array_values(array_filter($everyone, fn (string $id): bool => isset($wanted[$id])));
    }

    /**
     * The rows of these people, in their order.
     *
     * @param  list<string>  $employeeIds
     * @param  bool  $identified  whether each row carries the person's CURP, for a document that goes to the authority; a CURP
     *                            is decrypted only when it is shown
     * @return LazyCollection<int, AuthorityRow>
     */
    public function rowsOf(array $employeeIds, string $workCenterId, CarbonImmutable $from, CarbonImmutable $to, bool $identified = false): LazyCollection
    {
        $period = [$from->toDateString(), $to->toDateString()];
        $timezone = $this->timezones->forCenter($workCenterId);
        $weeks = [WeekPeriod::ofDate($from, $timezone), WeekPeriod::ofDate($to, $timezone)];
        // A day of slack: a change of clock inside the period never loses a week.
        $count = intdiv($weeks[1]->start()->getTimestamp() - $weeks[0]->start()->getTimestamp() + 86400, 7 * 86400) + 1;
        $size = max(1, min(config()->integer('attendance.report.chunk_size'), intdiv(self::PERSON_WEEKS, $count)));

        return LazyCollection::make(function () use ($employeeIds, $workCenterId, $period, $weeks, $size, $identified) {
            // The company's holidays of the weeks, once for every chunk: a day worked on one is flagged (art. 75).
            // One day past the last week: a shift of its Sunday night may run into a holiday.
            $holidays = array_flip($employeeIds === [] ? [] : $this->absences->holidaysBetween($weeks[0]->start(), $weeks[1]->end()->addDay()));
            // Who accepted the agreement with a badge and a PIN (criterio 6.1), once for every chunk: never the badge.
            $withBadge = $employeeIds === [] ? [] : $this->agreements->acceptedWithBadge($employeeIds);
            // Each person's CURP for the authority (Disposiciones de la STPS, Cuarta III), once for every chunk.
            $curps = $identified ? $this->identity->curps($employeeIds) : [];

            foreach (array_chunk($employeeIds, $size) as $chunk) {
                foreach ($this->chunk($chunk, $workCenterId, $period, $weeks, $holidays, $withBadge, $curps) as $row) {
                    yield $row;
                }
            }
        });
    }

    /**
     * @param  list<string>  $employeeIds
     * @param  array{string, string}  $period  its first and last local dates
     * @param  array{WeekPeriod, WeekPeriod}  $weeks  the weeks of those dates
     * @param  array<string, int>  $holidays  the company's holidays of the weeks, by Y-m-d
     * @param  array<string, true>  $withBadge  who accepted the agreement with a badge and a PIN, by employee id
     * @param  array<string, string>  $curps  each person's CURP, by employee id; who has none is not in it
     * @return list<AuthorityRow>
     */
    private function chunk(array $employeeIds, string $workCenterId, array $period, array $weeks, array $holidays, array $withBadge, array $curps): array
    {
        $schedules = ScheduleTimeline::of($employeeIds);
        [$byPerson, $returns] = EffectiveMarks::withReturns($employeeIds, $weeks[0]->start(), $weeks[1]->end(), $schedules);
        // A day of slack each side: a night's end, or the end a void points to, may fall past the weeks.
        $history = CorrectionHistory::of($employeeIds, $weeks[0]->startUtc()->subDay(), $weeks[1]->nextStartUtc()->addDay());
        $offline = $this->offlineMarks($byPerson, array_map(fn (array $void): string => $void['id'], array_merge(...array_map($history->voidsOf(...), $employeeIds))));
        $people = $this->roster->findMany($employeeIds);
        // Each person's tolerance is their base center's of today, also on a visit and in past weeks (criterio 4.1).
        $rules = $schedules->hasStartTimes() ? BaseRules::of(array_map(fn (RosterEntry $person): string => $person->workCenterId, $people)) : [];
        // A start on a visit is measured at the visited center's clock (criterio 2.6): their zones, only when there was a visit.
        $visitZones = $schedules->hasStartTimes() ? WorkedDay::visitZones(array_merge([], ...array_merge([], ...array_map(array_values(...), array_values($byPerson))))) : [];
        $answers = WeeklyConfirmation::query()->among('employee_id', $employeeIds)
            ->whereBetween('week_start', [$weeks[0]->start()->toDateString(), $weeks[1]->start()->toDateString()])
            ->get(['employee_id', 'week_start', 'status', 'digest', 'badge_id'])
            ->keyBy(fn (WeeklyConfirmation $answer): string => $answer->employee_id.' '.$answer->week_start->toDateString());
        $away = $this->away($employeeIds, $weeks[0]->start(), $weeks[1]->end());
        $latest = self::latestOfOpen($byPerson);
        // The name of each center of the company, archived too, only when a mark of the chunk was a visit (criterio 6.1).
        $visited = array_any($byPerson, fn (array $days): bool => array_any($days, fn (array $marks): bool => array_any($marks, fn (AttendanceMark $mark): bool => $mark->visit_center_id !== null)));
        $names = $visited ? array_column(array_map(fn (WorkCenterSummary $center): array => [$center->id, $center->name], $this->workCenters->all()), 1, 0) : [];

        // Each row waits for where its overtime stands, read once for the chunk (criterio 2.10).
        $pending = [];
        $decidable = [];

        foreach ($employeeIds as $id) {
            $person = $people[$id] ?? null;

            if ($person === null) {
                continue;
            }

            $tolerance = isset($rules[$id]) ? $rules[$id]->late_tolerance_minutes : 0;
            [$days, $voids] = self::withVoids($byPerson[$id] ?? [], $history->voidsOf($id));
            // A day away with no marks is a day of the report too: its week is read even with no mark in it.
            $days += array_fill_keys(array_keys($away[$id] ?? []), []);
            ksort($days);

            foreach (self::byWeek($days) as $monday => $days) {
                $hours = array_map(
                    fn (int $offset): DayHours => WorkedDay::hours($date = CarbonImmutable::parse($monday)->addDays($offset), $days[$date->toDateString()] ?? [], $schedules->on($id, $date), $tolerance, isset($away[$id][$date->toDateString()]), $visitZones),
                    range(0, 6),
                );
                $year = LegalLimits::yearOfWeek(CarbonImmutable::parse($monday));
                $summary = HoursCalculator::week($hours, $schedules->on($id, CarbonImmutable::parse($monday)->addDays(6))->shift_type ?? ShiftType::Day, $year);
                $answer = $answers->get("{$id} {$monday}");
                $doubleLeft = LegalLimits::weeklyOvertimeCapMinutes($year);
                $toDecide = OvertimeWeeks::fromSummary($summary, $days);

                foreach ($hours as $day) {
                    $date = $day->date->toDateString();
                    $overtime = $summary->overtimeByDay[$date] ?? 0;
                    $double = min($overtime, $doubleLeft);
                    $doubleLeft -= $double;
                    $marks = $days[$date] ?? [];
                    $dayVoids = $voids[$date] ?? [];
                    // A day away with no mark at all is of the center the person belongs to.
                    $center = $marks === [] ? ($dayVoids[0]['center'] ?? (isset($away[$id][$date]) ? $person->workCenterId : null)) : $marks[0]->work_center_id;

                    if ($date >= $period[0] && $date <= $period[1] && $center === $workCenterId) {
                        $notes = [...$history->notesFor($marks), ...array_map(fn (array $void): array => [$void['at']->getTimestamp(), $void['note']], $dayVoids)];
                        usort($notes, fn (array $a, array $b): int => $a[0] <=> $b[0]);
                        if (isset($toDecide[$date])) {
                            $decidable[$id][$date] = $toDecide[$date];
                        }
                        $pending[] = [$id, $date, fn (?string $approval): AuthorityRow => self::row($person, $curps[$id] ?? '', $marks, $day, [$overtime, $double], $summary, $answer, array_column($notes, 1), $away[$id][$date] ?? null, $offline, array_column($dayVoids, 'id'), $holidays, $latest[$id] ?? null, self::visits($marks, $names), isset($withBadge[$id]), $approval, array_any($marks, fn (AttendanceMark $mark): bool => isset($returns[$mark->id])))];
                    }
                }
            }
        }

        $approvals = self::approvals($decidable, $people, $rules);

        return array_map(fn (array $row): AuthorityRow => $row[2]($approvals[$row[0]][$row[1]] ?? null), $pending);
    }

    /**
     * Where each day with overtime to decide stands (criterio 2.10), only for whoever's base center asks it today: no query
     * without any such day, the base centers' rules only when the chunk has not read them yet, and the decisions in one.
     *
     * @param  array<string, array<string, int>>  $minutes  the minutes of the days to decide, by employee id then date
     * @param  array<string, RosterEntry>  $people
     * @param  array<string, AttendancePolicy>  $rules  the base centers' rules, when already read
     * @return array<string, array<string, string>> pending, authorized or not_authorized, by employee id then date
     */
    private static function approvals(array $minutes, array $people, array $rules): array
    {
        if ($minutes === []) {
            return [];
        }

        $rules = $rules === [] ? BaseRules::of(array_map(fn (RosterEntry $person): string => $person->workCenterId, $people)) : $rules;
        $asked = array_filter($minutes, fn (string $id): bool => $rules[$id]->overtime_requires_authorization ?? false, ARRAY_FILTER_USE_KEY);

        // Only the status: RH's reason never goes into the report.
        return array_map(fn (array $days): array => array_map(fn (array $state): string => $state['status']->value, $days), $asked === [] ? [] : OvertimeStates::of($asked));
    }

    /**
     * «De visita en <centro>» when one of the day's marks was taken at a center enabled for the person, naming each center once,
     * in the order of the marks (criterio 6.1); nothing otherwise.
     *
     * @param  list<AttendanceMark>  $marks
     * @param  array<string, string>  $names
     * @return list<string>
     */
    private static function visits(array $marks, array $names): array
    {
        $visits = array_values(array_unique(array_filter(array_map(fn (AttendanceMark $mark): ?string => $mark->visit_center_id === null ? null : $names[$mark->visit_center_id] ?? null, $marks))));
        $last = array_pop($visits);

        return $last === null ? [] : [self::VISIT.($visits === [] ? $last : implode(', ', $visits).' y '.$last)];
    }

    /**
     * The last mark of whoever has a day open that may still be going (from two days ago, whatever the zone), past the period too:
     * a start after it closes nothing. No query when nobody has one.
     *
     * @param  array<string, array<string, list<AttendanceMark>>>  $byPerson
     * @return array<string, string> mark id by employee id
     */
    private static function latestOfOpen(array $byPerson): array
    {
        $since = CarbonImmutable::now('UTC')->subDays(2)->toDateString();
        $open = array_filter($byPerson, fn (array $days): bool => array_any($days, fn (array $marks, string $date): bool => $date >= $since && WorkedDay::missingEnd($marks)));

        return EffectiveMarks::latestIds(array_keys($open));
    }

    /**
     * Who of these people was away which day of the weeks, with vacations or leave: one query.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, array<string, 'vacation'|'leave'>> by employee id and local date
     */
    private function away(array $employeeIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $away = [];

        foreach ($this->absences->between($from, $to, $employeeIds) as $absence) {
            // By local date: an absence is a date (midnight UTC), the weeks are local instants, so comparing instants loses its last day.
            $last = min($absence->to->toDateString(), $to->toDateString());

            for ($date = CarbonImmutable::parse(max($absence->from->toDateString(), $from->toDateString())); $date->toDateString() <= $last; $date = $date->addDay()) {
                $away[$absence->employeeId][$date->toDateString()] = $absence->kind;
            }
        }

        return $away;
    }

    /**
     * A person's days with the marks voided in them: a voided start on its own local date (its day, even with nothing
     * left), any other on the day it was part of: the last that opened before it, from the day before on. A day opens at
     * its first effective mark or at a start voided in it, whichever is earlier, so a night whose start and end were both
     * voided stays one day.
     *
     * @param  array<string, list<AttendanceMark>>  $days
     * @param  list<array{id: string, at: CarbonImmutable, type: string, center: string, timezone: string, note: CorrectionNote}>  $voids
     * @return array{array<string, list<AttendanceMark>>, array<string, list<array{id: string, at: CarbonImmutable, type: string, center: string, timezone: string, note: CorrectionNote}>>}
     */
    private static function withVoids(array $days, array $voids): array
    {
        $opens = [];

        foreach ($days as $day => $marks) {
            if (($first = $marks[0]->marked_at ?? null) !== null) {
                $opens[$day] = $first;
            }
        }
        foreach ($voids as $void) {
            if (CorrectionHistory::beginsDay($void['type'])) {
                $day = $void['at']->setTimezone($void['timezone'])->toDateString();
                $opens[$day] = isset($opens[$day]) ? $opens[$day]->min($void['at']) : $void['at'];
            }
        }
        ksort($opens);
        $byDate = [];

        foreach ($voids as $void) {
            $original = $void['at']->setTimezone($void['timezone']);
            $date = $original->toDateString();

            if (! CorrectionHistory::beginsDay($void['type'])) {
                foreach ($opens as $day => $opened) {
                    $date = $opened->lessThanOrEqualTo($void['at']) && $day >= $original->subDay()->toDateString() ? $day : $date;
                }
            }

            $byDate[$date][] = $void;
            $days[$date] ??= [];
        }

        ksort($days);

        return [$days, $byDate];
    }

    /**
     * A person's days by the Monday of their week, each week's days by date.
     *
     * @param  array<string, list<AttendanceMark>>  $days
     * @return array<string, array<string, list<AttendanceMark>>>
     */
    private static function byWeek(array $days): array
    {
        $weeks = [];
        foreach ($days as $date => $marks) {
            $weeks[CarbonImmutable::parse($date)->startOfWeek(CarbonInterface::MONDAY)->toDateString()][$date] = $marks;
        }

        return $weeks;
    }

    /**
     * @param  string  $curp  the person's CURP; empty when the company has not recorded it
     * @param  list<AttendanceMark>  $marks  the day's effective marks, in order of time; none when all were voided
     * @param  array{int, int}  $overtime  the day's overtime minutes and how many of them are paid double
     * @param  list<CorrectionNote>  $corrections  what was corrected or voided in the day, in order
     * @param  'vacation'|'leave'|null  $absence
     * @param  list<string>  $voidIds  the corrections that voided a mark of the day
     * @param  array<string, array{signer: string, decision: string|null, review: array{at: int, time: string, decision: string, reviewer: string, reviewedAt: string}|null}>  $offline  by mark id: see offlineMarks()
     * @param  array<string, int>  $holidays  the company's holidays, by Y-m-d
     * @param  string|null  $latestId  the person's last effective mark, when a day of theirs may still be going
     * @param  list<string>  $visits  «De visita en <centro>», when the day had a visit (visits())
     * @param  bool  $acceptedWithBadge  the person accepted the agreement with a badge and a PIN at the center's tablet
     * @param  string|null  $overtimeApproval  where its overtime stands, when the person's base center asks to authorize it
     * @param  bool  $returned  one of its starts returned to work after a day closed with its end (criterio 5.2)
     */
    private static function row(RosterEntry $person, string $curp, array $marks, DayHours $day, array $overtime, WeekSummary $week, ?WeeklyConfirmation $answer, array $corrections, ?string $absence, array $offline, array $voidIds, array $holidays, ?string $latestId, array $visits = [], bool $acceptedWithBadge = false, ?string $overtimeApproval = null, bool $returned = false): AuthorityRow
    {
        // The natural days it was worked on: a shift from Saturday night into Sunday worked on Sunday (arts. 71 and 75).
        $worked = WorkedDay::naturalDates($marks);
        $first = $marks[0] ?? null;
        $last = $marks === [] ? null : $marks[count($marks) - 1];
        // Each mark at the hour of the place it was taken.
        $local = fn (AttendanceMark $mark): CarbonImmutable => ($mark->marked_at ?? throw new LogicException("Mark [{$mark->id}] has no time."))->setTimezone($mark->timezone);
        $ended = $last?->type === MarkType::End;
        [$minutes, $double] = $overtime;
        $confirmed = $answer?->status === WeekStatus::Confirmed;
        // A day away with nothing marked nor voided in it: no evidence, no warning, and no answer unless its week has one.
        $awayOnly = $marks === [] && $voidIds === [];

        return new AuthorityRow(
            employeeId: $person->id,
            personName: $person->name,
            jobTitle: $person->jobTitle,
            localDate: $day->date->toDateString(),
            start: $first?->type === MarkType::Start ? $local($first)->format('H:i') : null,
            end: $ended ? $local($last)->format('H:i') : null,
            endDate: $ended ? $local($last)->toDateString() : null,
            breakMinutes: WorkedDay::breakMinutes($marks),
            workedMinutes: $day->workedMinutes,
            ordinaryMinutes: $day->restDay ? 0 : $day->workedMinutes - $minutes,
            doubleMinutes: $double,
            tripleMinutes: $minutes - $double,
            restDayMinutes: $day->restDay ? $day->workedMinutes : 0,
            evidence: $awayOnly ? '' : self::evidence($marks, $corrections !== []),
            corrections: array_map(fn (CorrectionNote $note): string => $note->text, $corrections),
            confirmation: match ($answer?->status) {
                WeekStatus::Confirmed => 'confirmado',
                WeekStatus::Disputed => 'objetada',
                default => $awayOnly ? '' : 'sin confirmar',
            },
            weekDigest: $confirmed ? ($answer->digest ?? '') : '',
            flags: $awayOnly ? [] : [
                ...self::flags($marks, $day, $minutes, $minutes - $double, $week, $offline, $latestId),
                ...($absence !== null && $marks !== [] ? [self::MARKED_WHILE_AWAY] : []),
                // What the law pays apart, for RH to pay it (criterios 2.5 and 2.9): the hours stay where 2.9 counts them.
                ...(array_intersect_key($holidays, array_flip($worked)) !== [] ? [self::HOLIDAY_WORKED] : []),
                ...(array_filter($worked, fn (string $date): bool => CarbonImmutable::parse($date)->isSunday()) !== [] ? [self::SUNDAY_WORKED] : []),
                ...$visits,
                ...($returned ? [self::RETURNED] : []),
                // How the week was answered, when it was at the center's tablet: never the badge.
                ...($answer?->badge_id === null ? [] : [$confirmed ? self::CONFIRMED_WITH_BADGE : self::DISPUTED_WITH_BADGE]),
                // How the agreement was accepted, when it was at the center's tablet (criterio 6.1): never the badge.
                ...($acceptedWithBadge ? [self::ACCEPTED_WITH_BADGE] : []),
            ],
            lateMinutes: $day->lateMinutes,
            timezone: self::zoneOf($first, $ended ? $last : null),
            absence: $absence,
            marks: array_map(fn (AttendanceMark $mark): array => ['id' => $mark->id, 'type' => $mark->type->value, 'date' => $local($mark)->toDateString(), 'time' => $local($mark)->format('H:i')], $marks),
            reviews: self::reviews([...array_map(fn (AttendanceMark $mark): string => $mark->id, $marks), ...$voidIds], $offline),
            overtimeApproval: $overtimeApproval,
            changes: array_map(fn (CorrectionNote $note): array => ['change' => $note->change, 'requested' => $note->requested, 'reason' => $note->reason], $corrections),
            curp: $curp,
        );
    }

    /**
     * The zone of a day with the offset of its start and, when the end has another (the repeated hour), of its end: the
     * hour repeated by a change of time always carries its offset (design of time zones §3.8).
     */
    private static function zoneOf(?AttendanceMark $first, ?AttendanceMark $end): string
    {
        if ($first?->marked_at === null) {
            return '';
        }

        $offset = fn (CarbonImmutable $at): string => 'UTC'.str_replace('-', '−', $at->format('P'));
        $start = $offset($first->marked_at->setTimezone($first->timezone));
        $last = $end?->marked_at === null ? $start : $offset($end->marked_at->setTimezone($end->timezone));

        return ($last === $start ? $start : "{$start} a {$last}").' · '.$first->timezone;
    }

    /**
     * «Marcó sin conexión (firmó con su llave de acceso)»: with the key that signed each of the day's marks made without a
     * connection, once each.
     *
     * @param  array<array-key, array{signer: string, decision: string|null}>  $fromOffline
     */
    private static function offlineFlag(array $fromOffline): string
    {
        $signed = array_values(array_unique(array_map(fn (array $mark): string => self::SIGNED_WITH[$mark['signer']] ?? '', $fromOffline)));

        return self::OFFLINE.' ('.implode(' y ', array_filter($signed)).')';
    }

    /**
     * Of the marks that count, the ones made without a connection or that correct one (down their whole chain of
     * corrections: the root says who signed it), with the key that signed the original and where RH's review of the mark
     * itself stands (`verified`, `incorrect`, or none): one query for everyone. And the review that stands over the root: who
     * made it and when, at the hour of the place the mark was taken, and the time the mark had when it was reviewed. An
     * incorrect one always comes with its correction, so it shows over the corrected mark, or over the correction that voided it; a verification shows only over the
     * mark it verified, not over one RH changed afterwards. The names of the reviewers come from the company's members,
     * asked once per request, and only when some mark was reviewed.
     *
     * @param  array<string, array<string, list<AttendanceMark>>>  $byPerson
     * @param  list<string>  $voidIds  the corrections that voided a mark: the review of the mark each voided shows over them
     * @return array<string, array{signer: string, decision: string|null, review: array{at: int, time: string, decision: string, reviewer: string, reviewedAt: string}|null}> by mark id
     */
    private function offlineMarks(array $byPerson, array $voidIds): array
    {
        $ids = $voidIds;
        foreach ($byPerson as $days) {
            foreach ($days as $marks) {
                foreach ($marks as $mark) {
                    $ids[] = $mark->id;
                }
            }
        }

        $marks = [];

        foreach (OfflineOrigins::of($ids) as $id => $origin) {
            $decision = $origin['decision'];
            $marks[$id] = [
                'signer' => $origin['signer'],
                'decision' => $origin['untouched'] ? $decision : null,
                'review' => $decision !== null && ($origin['untouched'] || $decision === ReviewDecision::Incorrect->value) ? $this->review($origin, $decision) : null,
            ];
        }

        return $marks;
    }

    /**
     * The reviews of these marks, in order of the time the marks had when they were reviewed.
     *
     * @param  list<string>  $markIds  the day's marks in force and the corrections that voided one
     * @param  array<string, array{signer: string, decision: string|null, review: array{at: int, time: string, decision: string, reviewer: string, reviewedAt: string}|null}>  $offline
     * @return list<array{time: string, decision: string, reviewer: string, reviewedAt: string}>
     */
    private static function reviews(array $markIds, array $offline): array
    {
        $reviews = array_filter(array_map(fn (string $id): ?array => $offline[$id]['review'] ?? null, $markIds));
        usort($reviews, fn (array $a, array $b): int => $a['at'] <=> $b['at']);

        return array_map(fn (array $review): array => ['time' => $review['time'], 'decision' => $review['decision'], 'reviewer' => $review['reviewer'], 'reviewedAt' => $review['reviewedAt']], $reviews);
    }

    /**
     * @param  array{markedAt: string|null, timezone: string|null, reviewerId: int|null, reviewedAt: string|null}  $origin
     * @return array{at: int, time: string, decision: string, reviewer: string, reviewedAt: string}|null
     */
    private function review(array $origin, string $decision): ?array
    {
        ['markedAt' => $markedAt, 'timezone' => $timezone, 'reviewerId' => $reviewerId, 'reviewedAt' => $reviewedAt] = $origin;

        if ($markedAt === null || $timezone === null || $reviewerId === null || $reviewedAt === null) {
            return null;
        }

        return [
            'at' => CarbonImmutable::parse($markedAt)->getTimestamp(),
            'time' => CarbonImmutable::parse($markedAt)->setTimezone($timezone)->format('H:i'),
            'decision' => $decision,
            'reviewer' => $this->members->find($reviewerId)->name ?? self::REVIEWER_GONE,
            'reviewedAt' => CarbonImmutable::parse($reviewedAt)->setTimezone($timezone)->format('Y-m-d H:i'),
        ];
    }

    /**
     * The weakest evidence of the day's marks (criterio 5.3): a day is as strong as its weakest mark.
     *
     * @param  list<AttendanceMark>  $marks
     */
    private static function evidence(array $marks, bool $corrected): string
    {
        $weakest = $corrected ? EvidenceLevel::Corrected : EvidenceLevel::Strong;
        foreach ($marks as $mark) {
            $level = $mark->method->evidence();
            $weakest = self::RANK[$level->value] > self::RANK[$weakest->value] ? $level : $weakest;
        }

        return self::EVIDENCE[$weakest->value];
    }

    /**
     * @param  list<AttendanceMark>  $marks
     * @param  array<string, array{signer: string, decision: string|null, review: array{at: int, time: string, decision: string, reviewer: string, reviewedAt: string}|null}>  $offline
     * @return list<string>
     */
    private static function flags(array $marks, DayHours $day, int $overtime, int $triple, WeekSummary $week, array $offline, ?string $latestId): array
    {
        if ($marks === []) {
            return ['Sin marcas vigentes'];
        }

        // A day the person is still working, as «Mi semana» says, by the date where it started: not missing its end yet.
        $open = WorkedDay::missingEnd($marks) && WorkedDay::stillOpen($marks, $day->date, $latestId, $marks[0]->timezone);

        $fromOffline = array_filter(array_map(fn (AttendanceMark $mark): ?array => $offline[$mark->id] ?? null, $marks));
        // Only a mark that is itself made without a connection waits for review (or was verified): a correction of one does not.
        $waiting = array_filter($marks, fn (AttendanceMark $mark): bool => in_array($mark->method, [MarkMethod::OfflineQr, MarkMethod::OfflineDeclared], true));

        return array_keys(array_filter([
            // Its own method (criterio 4.5): no zone nor QR was asked, the position proves where.
            self::FIELD => array_filter($marks, fn (AttendanceMark $mark): bool => in_array($mark->method, [MarkMethod::Field, MarkMethod::FieldUnlocated], true)) !== [],
            self::KIOSK => array_filter($marks, fn (AttendanceMark $mark): bool => $mark->method === MarkMethod::KioskBadge) !== [],
            self::offlineFlag($fromOffline) => $fromOffline !== [],
            self::TO_VERIFY => array_filter($waiting, fn (AttendanceMark $mark): bool => ($offline[$mark->id]['decision'] ?? null) === null) !== [],
            self::VERIFIED => array_filter($waiting, fn (AttendanceMark $mark): bool => ($offline[$mark->id]['decision'] ?? null) === ReviewDecision::Verified->value) !== [],
            'Sin marca de inicio' => $marks[0]->type !== MarkType::Start,
            self::IN_PROGRESS => $open,
            self::MISSING_END => WorkedDay::missingEnd($marks) && ! $open,
            'Más de 12 h trabajadas en el día (art. 68)' => $day->workedMinutes > LegalLimits::DAY_TOTAL_MAX,
            'Más de 4 h extra en el día (art. 66)' => $overtime > LegalLimits::DAILY_OVERTIME_MAX,
            'Horas extra en más de 4 días de la semana (art. 66)' => $overtime > 0 && in_array(OverLimit::OvertimeDaysOver4, $week->flags, true),
            'Rebasó el tope de horas extra de la semana' => $triple > 0,
            'Más de 4 h triples en la semana (art. 68)' => $triple > 0 && in_array(OverLimit::TripleCapExceeded, $week->flags, true),
        ]));
    }
}
