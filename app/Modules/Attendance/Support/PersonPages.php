<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Signatures\Contracts\SignatureRecords;
use App\Modules\Signatures\Data\SignatureSummary;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\WorkerAccess\Contracts\WorkerBadges;
use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use App\Modules\WorkerAccess\Data\BadgeSummary;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * What RH's page of one person sends to the browser (board Persona): who they are; one week of their registro, read in the
 * zone of their center as «Mi semana» reads it but with no address of their device, each mark with how it was taken
 * (MarkEvidence), the start agreed for each day, the tolerance of their base center and, when it asks it, where the
 * authorization of each day with overtime stands (its reason only for whoever manages the registro); their last weeks, up to eight (PersonWeeks), each with the internal
 * cap of their base center it went past; their requests to
 * correct the record, ten at a time, the newest first, with how many wait; their agreed schedule beside what they did on
 * average; whether they linked a device and accepted the agreement. Never a coordinate: the zone and the meters only for
 * whoever manages the registro, and so what the person and RH wrote (M4). A person who is not of the company is a 404.
 */
final readonly class PersonPages
{
    private const int PER_PAGE = 10; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private Roster $roster, private WorkCenters $workCenters, private Timezones $timezones, private WorkerCredentials $credentials, private AgreementStatus $agreements, private WorkerBadges $badges, private SignatureRecords $actas, private Companies $companies) {}

    /**
     * @return array<string, mixed>
     */
    public function show(string $employeeId, string $week, bool $canManage): array
    {
        $person = $this->roster->find($employeeId) ?? abort(404);
        $period = WeekPeriod::asked($week, $this->timezones->forCenter($person->workCenterId));
        $schedules = ScheduleTimeline::of([$person->id]);
        // The rules of their base center of today, also on a visit and of past weeks (criterio 4.1): the tolerance, the
        // internal cap of overtime (criterio 2.3), which only RH's page tells, and whether its overtime asks authorization (2.10).
        $rules = BaseRules::of([$person->id => $person->workCenterId])[$person->id];
        $tolerance = $schedules->hasStartTimes() ? $rules->late_tolerance_minutes : 0;
        // What the person and RH wrote is free text, and may be medical (criterio v0.12, M4): only whoever manages the registro
        // reads it; whoever only reads sees that the week was disputed, a mark corrected or found incorrect, how a request ended.
        $view = PersonWeek::view($person->id, $person->name, $period, fn (array $marks): array => MarkEvidence::of($marks, $canManage), words: $canManage, visitStarts: true, acta: true, overtimeAsked: $rules->overtime_requires_authorization, returns: true);
        $recent = PersonWeeks::of($person->id, $period, $schedules, $person->hiredOn, $rules->internal_overtime_cap_hours);
        $agreed = $schedules->on($person->id, $period->end());
        $acceptance = $this->agreements->acceptance($person->id);
        // The actas shown, read at once and only when there is one (spec «Firma por documento» §7): never their stroke nor text.
        $ids = array_values(array_filter([$acceptance['signatureId'] ?? null, $view['signatureId'] ?? null], is_string(...)));
        $actas = $ids === [] ? [] : $this->actas->summaries($ids);
        $agreementActa = $actas[$acceptance['signatureId'] ?? ''] ?? null;
        // The acta of the week's answer: its level and folio to whoever reads the page, its text (a dispute's reason) only to whoever manages.
        $answerActa = $actas[$view['signatureId'] ?? ''] ?? null;

        return [
            'person' => [
                'id' => $person->id,
                'name' => $person->name,
                'jobTitle' => $person->jobTitle,
                'center' => $this->workCenters->findActive($person->workCenterId)->name ?? '—',
                'active' => $person->active,
            ],
            // The centers RH enabled for the person besides their own (criterio 4.2), to whoever reads the page.
            'alsoMarksIn' => ['base' => $person->workCenterId, 'centers' => PersonCenters::named($person->id, $person->workCenterId)],
            'week' => [
                'start' => $period->start()->toDateString(),
                'end' => $period->end()->toDateString(),
                'previous' => $period->start()->subWeek()->toDateString(),
                'next' => $period->isOver() ? $period->start()->addWeek()->toDateString() : null,
                ...array_diff_key($view, array_flip(['name', 'week', 'digest', 'signatureId'])),
                'answerActa' => $answerActa === null ? null : ['label' => "{$answerActa->levelLabel} · folio {$answerActa->folio}", 'url' => $canManage ? $this->acta($answerActa)['url'] ?? null : null],
                // Away all week with nothing marked: nothing to answer, as its line of the eight weeks says (#240).
                'status' => $recent['viewed'] === 'away' ? 'away' : $view['status'],
                'days' => array_map(fn (array $day, int $offset): array => [
                    ...$day,
                    // The start agreed for the day and the minutes of grace after it: la línea del día marks them.
                    'scheduledStart' => self::start($schedules->on($person->id, $date = $period->start()->addDays($offset)), $date->isoWeekday()),
                    'tolerance' => $tolerance,
                    // A day begun on a visit to a center on another clock: where that start falls at this clock, and the center.
                    'visitStart' => self::visitStart($day),
                ], array_values($view['days']), range(0, 6)),
            ],
            'weeks' => $recent['weeks'],
            // The hire date, when the list starts there instead of eight weeks back.
            'weeksSince' => $recent['since'],
            'corrections' => $this->corrections($person->id, $period->timezone(), $canManage),
            'pendingCorrections' => CorrectionRequest::query()->where('employee_id', $person->id)->where('status', CorrectionStatus::Pending)->count(),
            'schedule' => [
                'days' => $agreed === null ? null : array_map(fn (int $weekday): array => [
                    'minutes' => $agreed->minutes_by_weekday[$weekday] ?? 0,
                    'start' => $agreed->starts_by_weekday[$weekday] ?? null,
                ], range(1, 7)),
                // A schedule in force since always has no date worth saying.
                'validFrom' => $agreed === null || $agreed->valid_from->toDateString() === AttendanceSchedule::SINCE_ALWAYS ? null : $agreed->valid_from->toDateString(),
                'remote' => $agreed?->work_mode->value === 'remote',
                // None in effect that week, but one starts later: not a person without a schedule.
                'startsOn' => $schedules->startsAfter($person->id, $period->end()),
                'real' => $recent['real'],
            ],
            'device' => ($this->credentials->countsByEmployee([$person->id])[$person->id]->active ?? 0) > 0,
            // The badge in use for the center's tablet (criterio 5.5): since when, its PIN chosen or not, its lock; never its code.
            'badge' => self::badge($this->badges->summaries([$person->id])[$person->id] ?? null),
            'agreementVersion' => $acceptance['version'] ?? null,
            // Signed with a badge and a PIN at the center's tablet instead of a key (criterio 6.1), before the actas or in its acta; never the badge.
            'agreementWithBadge' => ($acceptance['withBadge'] ?? false) || $agreementActa?->levelLabel === AgreementStatus::AT_TABLET,
            // The acta of the acceptance: its level and folio, and where RH prints it; none for an acceptance from before the actas.
            'agreementActa' => $this->acta($agreementActa),
            'canManage' => $canManage,
        ];
    }

    /** @return array{label: string, url: string}|null */
    private function acta(?SignatureSummary $acta): ?array
    {
        return $acta === null ? null : ['label' => "{$acta->levelLabel} · folio {$acta->folio}", 'url' => route('tenant.signatures.print', [$this->companies->current()->slug, $acta->id])];
    }

    /** @return array{issuedAt: string, pinChosen: bool, lockedUntil: ?string}|null */
    private static function badge(?BadgeSummary $badge): ?array
    {
        return $badge === null ? null : [
            'issuedAt' => $badge->issuedAt->toIso8601String(),
            'pinChosen' => $badge->pinChosen,
            'lockedUntil' => $badge->lockedUntil?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $day
     * @return array{center: string, at: int}|null
     */
    private static function visitStart(array $day): ?array
    {
        $marks = is_array($day['marks'] ?? null) ? $day['marks'] : [];
        $first = array_find($marks, fn (mixed $mark): bool => is_array($mark) && ($mark['type'] ?? null) === 'start');
        $center = is_array($first) ? ($first['visit'] ?? null) : null;

        return is_int($day['visitStart'] ?? null) && is_string($center) ? ['center' => $center, 'at' => $day['visitStart']] : null;
    }

    private static function start(?AttendanceSchedule $schedule, int $weekday): ?int
    {
        return $schedule?->starts_by_weekday[$weekday] ?? null;
    }

    /**
     * @return LengthAwarePaginator<int, array{id: string, type: string, date: string, time: string, status: string, reason: string|null, note: string|null, askedAt: string}>
     */
    private function corrections(string $employeeId, string $timezone, bool $canManage): LengthAwarePaginator
    {
        return CorrectionRequest::query()->where('employee_id', $employeeId)->latest()->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['id', 'type', 'proposed_at', 'status', 'reason', 'note', 'created_at'], 'corrections')
            ->withQueryString()
            ->through(fn (CorrectionRequest $request): array => [
                'id' => $request->id,
                'type' => $request->type->value,
                'date' => $request->proposed_at->setTimezone($timezone)->toDateString(),
                'time' => $request->proposed_at->setTimezone($timezone)->format('H:i'),
                'status' => $request->status->value,
                // What the person asked and RH answered: only for whoever manages the registro (M4).
                'reason' => $canManage ? $request->reason : null,
                'note' => $canManage ? $request->note : null,
                'askedAt' => $request->created_at->setTimezone($timezone)->toDateString(),
            ]);
    }
}
