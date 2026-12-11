<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Actions\ConfirmWeek;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\OverLimit;
use App\Modules\Attendance\Enums\ReviewDecision;
use App\Modules\Attendance\Enums\ShiftType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\MarkReview;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Leave\Contracts\Absences;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * What «Mi semana» shows a person of one of their weeks (criterio 8.1): their marks day by day (type, local time, whether
 * it falls on the next day and whether RH corrected it), whether they were away that day with approved vacations or a
 * leave (never its type), the minutes of each day and of the week as criterio 2.9 splits
 * them, the limits broken, a day left with no end (unless it is the one still open now), their answer, the version of the
 * week they read (`digest`, sent back with their answer) and why it cannot be confirmed yet (`blocked`: no marks, its
 * last day still open, or days without cover; those days are also listed in `uncoveredDays`, and each day says whether a
 * mark is `required` of it and `uncovered`: WeekCompleteness). Never where a mark was taken, nor the device. Counted from the marks every time. The week is
 * read in the zone of the person's center (the week's own); each mark shows the time of the place it was taken, with
 * that zone when it is another, and whether it was taken at another center (a trip: no lateness that day; on a visit to a
 * center enabled for the person, the lateness reads that center's clock, criterio 2.6). Each day is
 * read with the schedule in effect that day (ScheduleTimeline), so a change in the middle of the week splits it.
 */
final class PersonWeek
{
    /**
     * @return array<string, mixed>
     */
    public static function of(string $employeeId, string $name, WeekPeriod $week, string $slug): array
    {
        $view = self::view($employeeId, $name, $week, overtimeAsked: OvertimeRules::requiring([$employeeId]) !== []);
        $start = $week->start()->toDateString();
        $blocked = $view['status'] === 'pending' && $view['blocked'] === null;

        return [
            // The person reads their own words: whether they disputed is said by them.
            ...array_diff_key($view, ['disputed' => true]),
            'confirmUrl' => $blocked ? route('attendance.device.week.confirm', [$slug, $start]) : null,
            'disputeUrl' => in_array($view['status'], ['pending', 'confirmed'], true) ? route('attendance.device.week.dispute', [$slug, $start]) : null,
            'previousUrl' => route('attendance.device.week.show', [$slug, $week->start()->subWeek()->toDateString()]),
            'nextUrl' => $week->isOver() ? route('attendance.device.week.show', [$slug, $week->start()->addWeek()->toDateString()]) : null,
        ];
    }

    /**
     * The week as the app reads it (contract docs/api/jornada.md §1): what «Mi semana» shows, with whether it may be confirmed or
     * disputed now and the Mondays of the weeks around it instead of the portal's addresses.
     *
     * @return array<string, mixed>
     */
    public static function forApp(string $employeeId, string $name, WeekPeriod $week): array
    {
        $view = self::view($employeeId, $name, $week, overtimeAsked: OvertimeRules::requiring([$employeeId]) !== []);

        return [
            // The person reads their own words: whether they disputed is said by them.
            ...array_diff_key($view, ['disputed' => true]),
            'mayConfirm' => $view['status'] === 'pending' && $view['blocked'] === null,
            'mayDispute' => in_array($view['status'], ['pending', 'confirmed'], true),
            'previous' => $week->start()->subWeek()->toDateString(),
            'next' => $week->isOver() ? $week->start()->addWeek()->toDateString() : null,
        ];
    }

    /**
     * The same week with no address of the person's device: what RH's panel reads of it. `$extra` adds to each mark what
     * the caller reads of all the week's marks at once (by mark id).
     *
     * `$words` false leaves out what the person and RH wrote (their reason to dispute, RH's notes, the reason of a correction):
     * whoever only reads the registro on RH's panel learns that it was written, never the words (criterio v0.12, M4).
     *
     * `$visitStarts` adds to each day, for la línea del día of RH's page, its start agreed at the clock of the center it began a
     * visit at, told at the week's clock (WorkedDay::visitStart), or null.
     *
     * `$acta` adds the id of the acta of the answer (`signatureId`), for RH's page to read its folio: never to the person's device
     * nor the tablet, which read the week without it.
     *
     * `$overtimeAsked` adds to each day where its overtime's authorization stands (criterio 2.10), when the person's base center
     * asks it: `{status, reason}` of a day with overtime that can be decided (not one still open or with no end), null on the
     * rest; the reason only with `$words`. Null leaves it out, as the center's tablet does. Never part of the week's digest:
     * deciding is not about what was marked, and never reopens a confirmed week.
     *
     * `$returns` adds to each mark, for RH's page, whether it is a start that returned to work after a day closed with its end
     * (`returned`, criterio 5.2): told from the marks in effect, never stored; and what the person wrote on returning
     * (`returnReason`) only with `$words`.
     *
     * @param  (Closure(list<AttendanceMark>): array<string, array<string, mixed>>)|null  $extra
     * @return array{name: string, week: array{start: string, end: string}, status: string, answeredAt: string|null, answeredWithBadge: bool, disputed: bool, disputeReason: string|null, resolution: string|null, digest: string, blocked: string|null, uncoveredDays: list<string>, days: array<int, array<string, mixed>>, requests: list<array<string, mixed>>, signatureId?: string|null, summary: array<string, mixed>}
     */
    public static function view(string $employeeId, string $name, WeekPeriod $week, ?Closure $extra = null, bool $words = true, bool $visitStarts = false, bool $acta = false, ?bool $overtimeAsked = null, bool $returns = false): array
    {
        $timezone = $week->timezone();
        $schedules = ScheduleTimeline::of([$employeeId]);
        [$byPerson, $returning] = EffectiveMarks::withReturns([$employeeId], $week->start(), $week->end(), $schedules);
        $byDay = $byPerson[$employeeId];
        $latest = EffectiveMarks::latestIds([$employeeId])[$employeeId] ?? null;
        $absences = WeekDigest::absences($employeeId, $week);
        $away = AbsentDays::of($absences, $week)[$employeeId] ?? [];
        $person = resolve(Roster::class)->find($employeeId) ?? throw new LogicException("Employee [{$employeeId}] is not of the company.");
        // Those of the law always and, with Vacaciones y permisos, the company's (Absences::holidaysBetween).
        $holidays = resolve(Absences::class)->holidaysBetween($week->start(), $week->end());
        $completeness = WeekCompleteness::of($week, $byDay, $schedules, $employeeId, $away, $holidays, $person->hiredOn);
        // Without Vacaciones y permisos nobody can justify a day: it is neither asked nor listed (criterio 5.2).
        $completeness = resolve(Companies::class)->current()->allows('vacations') ? $completeness : $completeness->withoutUncovered();
        // The tolerance of their base center, also on a visit (criterio 4.1), read only when a schedule has start times: a
        // week without them costs no query more.
        $tolerance = $schedules->hasStartTimes() ? BaseRules::of([$employeeId => $person->workCenterId])[$employeeId]->late_tolerance_minutes : 0;
        // A start on a visit is measured at the visited center's clock (criterio 2.6): its zone, none read without visits.
        $visitZones = $schedules->hasStartTimes() ? WorkedDay::visitZones(array_merge([], ...array_values($byDay))) : [];
        $reviews = self::reviews($byDay);
        $added = $extra === null ? [] : $extra(array_merge([], ...array_values($byDay)));
        $reasons = $returns && $words ? ReturnToWork::reasons(array_values(array_filter(array_merge([], ...array_values($byDay)), fn (AttendanceMark $mark): bool => isset($returning[$mark->id])))) : [];
        $days = [];
        $hours = [];

        foreach (range(0, 6) as $offset) {
            $date = $week->start()->addDays($offset);
            $marks = $byDay[$date->toDateString()] ?? [];
            $schedule = $schedules->on($employeeId, $date);
            $hours[] = $day = WorkedDay::hours($date, $marks, $schedule, $tolerance, isset($away[$offset]), $visitZones);

            $days[] = [
                'date' => $date->toDateString(),
                'marks' => array_map(fn (AttendanceMark $mark): array => [
                    ...self::mark($mark, $date, $timezone, $reviews[$mark->id] ?? null, $words),
                    ...$added[$mark->id] ?? [],
                    ...$returns ? ['returned' => isset($returning[$mark->id]), 'returnReason' => $reasons[$mark->id] ?? null] : [],
                ], $marks),
                'workedMinutes' => $day->workedMinutes,
                'scheduledMinutes' => $day->scheduledMinutes,
                'restDay' => $day->restDay,
                'lateMinutes' => $day->lateMinutes,
                'missingEnd' => WorkedDay::missingEnd($marks) && ! WorkedDay::stillOpen($marks, $date, $latest, $timezone),
                // Approved vacations or a leave: the day is not one they missed. Its marks, if any, still count.
                'absence' => $away[$offset] ?? null,
                // A holiday is shown on the day, so nobody takes it for one to work or to ask as vacations.
                'holiday' => in_array($date->toDateString(), $holidays, true),
                // Whether a mark is asked of this day (criterio 5.2) and it is still missing; a rest day, a holiday, a day away or one not over is not.
                ...$completeness->day($offset),
                ...$visitStarts ? ['visitStart' => WorkedDay::visitStart($date, $marks, $schedule->starts_by_weekday[$date->isoWeekday()] ?? null, $visitZones)] : [],
            ];
        }

        $summary = HoursCalculator::week($hours, $schedules->on($employeeId, $week->end())->shift_type ?? ShiftType::Day, LegalLimits::yearOfWeek($week->start()));
        // Of each day's minutes, how many were overtime (for the bar of the week): the calculator's, never a second count.
        $days = array_map(fn (array $day): array => [...$day, 'overtimeMinutes' => $summary->overtimeByDay[$day['date']] ?? 0], $days);

        if ($overtimeAsked !== null) {
            $approvals = self::approvals($employeeId, $overtimeAsked ? OvertimeWeeks::fromSummary($summary, $byDay) : [], $words);
            $days = array_map(fn (array $day): array => [...$day, 'overtimeApproval' => $approvals[$day['date']] ?? null], $days);
        }
        $answer = WeeklyConfirmation::query()->where('employee_id', $employeeId)->where('week_start', $week->start()->toDateString())->first();
        $status = $answer?->status->value ?? ($week->isOver() ? 'pending' : 'open');
        $start = $week->start()->toDateString();
        $marks = array_merge([], ...array_values($byDay));
        $blocked = $status === 'pending' ? ConfirmWeek::blocker($marks, $completeness) : null;

        return [
            'name' => $name,
            'week' => ['start' => $start, 'end' => $week->end()->toDateString()],
            'status' => $status,
            'answeredAt' => $answer === null ? null : ($answer->confirmed_at ?? $answer->disputed_at)?->setTimezone($timezone)->format('Y-m-d H:i'),
            // Answered with a badge and a PIN at the center's tablet instead of a key (criterio 6.1); never the badge.
            'answeredWithBadge' => $answer?->badge_id !== null,
            'disputed' => $answer?->reason !== null,
            'disputeReason' => $words ? $answer?->reason : null,
            // RH's answer to their dispute, with the week back to them (criterio 5.2).
            'resolution' => $words ? $answer?->resolution_note : null,
            'digest' => WeekDigest::ofMarks($marks, $absences),
            'blocked' => $blocked,
            // The days to cover, also with the block off: the person sees what is missing even if they can confirm.
            'uncoveredDays' => $completeness->uncoveredDays(),
            'days' => $days,
            'requests' => self::requests($employeeId, $week, $marks, $timezone, $words),
            ...$acta ? ['signatureId' => $answer?->signature_id] : [],
            'summary' => [
                'ordinaryMinutes' => $summary->ordinaryMinutes,
                'overtimeMinutes' => $summary->overtimeMinutes,
                'doubleMinutes' => $summary->doubleMinutes,
                'tripleMinutes' => $summary->tripleMinutes,
                'restDayMinutes' => $summary->restDayMinutes,
                'flags' => array_map(fn (OverLimit $flag): string => $flag->value, $summary->flags),
            ],
        ];
    }

    /**
     * Where the authorization of each day with overtime stands, read from the decisions only: the minutes are this week's,
     * counted live. A week with none reads nothing.
     *
     * @param  array<string, int>  $minutes  by date
     * @return array<string, array{status: string, reason: string|null}>
     */
    private static function approvals(string $employeeId, array $minutes, bool $words): array
    {
        return $minutes === [] ? [] : array_map(fn (array $state): array => [
            'status' => $state['status']->value,
            'reason' => $words ? $state['reason'] : null,
        ], OvertimeStates::of([$employeeId => $minutes])[$employeeId]);
    }

    /**
     * Where RH's review of each mark made without a connection stands: the decision in force, by mark id, in one query that a
     * week with none does not make.
     *
     * @param  array<string, list<AttendanceMark>>  $byDay
     * @return array<string, MarkReview>
     */
    private static function reviews(array $byDay): array
    {
        $offline = array_filter(array_merge([], ...array_values($byDay)), fn (AttendanceMark $mark): bool => self::offline($mark));

        return MarkReview::latestByMark(array_values(array_map(fn (AttendanceMark $mark): string => $mark->id, $offline)));
    }

    private static function offline(AttendanceMark $mark): bool
    {
        return in_array($mark->method, [MarkMethod::OfflineQr, MarkMethod::OfflineDeclared], true);
    }

    /**
     * @return array{id: string, type: string, time: string, clock: string|null, away: bool, nextDay: bool, corrected: bool, reason: string|null, evidence: string, offline: bool, review: string|null, reviewNote: string|null}
     */
    private static function mark(AttendanceMark $mark, CarbonImmutable $date, string $timezone, ?MarkReview $review, bool $words): array
    {
        $at = ($mark->marked_at ?? throw new LogicException("Mark [{$mark->id}] has no time."))->setTimezone($mark->timezone);
        $corrected = $mark->method === MarkMethod::Correction;

        return [
            'id' => $mark->id,
            'type' => $mark->type->value,
            'time' => $at->format('H:i'),
            // Whose hour it is, when not the week's own zone: «14:00 · hora de Tijuana».
            'clock' => $mark->timezone === $timezone ? null : $mark->timezone,
            'away' => $mark->away_center_id !== null,
            'nextDay' => $at->toDateString() !== $date->toDateString(),
            'corrected' => $corrected,
            // Why it was corrected (criterio 8.1): the person sees the reason of every correction of their record.
            'reason' => $corrected && $words ? $mark->reason : null,
            // How much the mark proves, to say it in words (criterio 5.3).
            'evidence' => $mark->method->evidence()->value,
            // Made without a connection, and where RH's review of it stands (criterio 5.4): every one waits for it, with a QR or
            // without; the note is shown with `incorrect`, the way RH told the person what was wrong.
            'offline' => self::offline($mark),
            'review' => self::offline($mark) ? ($review?->decision->value ?? 'pending') : null,
            'reviewNote' => $words && $review?->decision === ReviewDecision::Incorrect ? $review->note : null,
        ];
    }

    /**
     * The person's requests to correct the week: of a time or a day in it, or of one of its marks, each with its day and the
     * hour its mark had. RH's note with the resolved ones.
     *
     * @param  list<AttendanceMark>  $marks
     * @return list<array{id: string, markId: string|null, type: string, day: string, date: string, time: string, previous: string|null, status: string, superseded: bool, note: string|null}>
     */
    private static function requests(string $employeeId, WeekPeriod $week, array $marks, string $timezone, bool $words): array
    {
        $ids = array_map(fn (AttendanceMark $mark): string => $mark->id, $marks);
        $requests = array_values(CorrectionRequest::query()->where('employee_id', $employeeId)
            ->where(fn (Builder $query) => $query->whereBetween('proposed_at', [$week->startUtc(), $week->nextStartUtc()->subMicrosecond()])
                ->orWhereBetween('day', [$week->start()->toDateString(), $week->end()->toDateString()])
                ->orWhereIn('mark_id', $ids))
            ->orderBy('created_at')->orderBy('id')
            ->get(['id', 'mark_id', 'type', 'proposed_at', 'day', 'status', 'note', 'resolved_at', 'created_at'])->all());
        // A request of a mark is shown at the hour where the mark was taken, as it was asked; one of a mark added, the week's.
        $zones = [];
        foreach ($marks as $mark) {
            $zones[$mark->corrects_mark_id ?? $mark->id] = $zones[$mark->id] = $mark->timezone;
        }
        $corrected = array_values(array_filter(array_map(fn (CorrectionRequest $request): ?string => $request->mark_id, $requests)));
        // The mark a request corrects, also once another replaced it.
        $originals = $corrected === [] ? [] : AttendanceMark::query()->where('employee_id', $employeeId)->whereIn('id', $corrected)
            ->get(['id', 'marked_at', 'timezone'])->keyBy('id')->all();

        return array_map(function (CorrectionRequest $request) use ($requests, $zones, $originals, $timezone, $words): array {
            $original = $originals[$request->mark_id ?? ''] ?? null;
            $at = $request->proposed_at->setTimezone($original->timezone ?? $zones[$request->mark_id ?? ''] ?? $timezone);

            return [
                'id' => $request->id,
                'markId' => $request->mark_id,
                'type' => $request->type->value,
                'day' => $request->dayDate(),
                'date' => $at->toDateString(),
                'time' => $at->format('H:i'),
                'previous' => $original === null ? null : $original->marked_at?->setTimezone($original->timezone)->format('H:i'),
                'status' => $request->status->value,
                'superseded' => $request->supersededIn($requests),
                'note' => $words ? $request->note : null,
            ];
        }, $requests);
    }
}
