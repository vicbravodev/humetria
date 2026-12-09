<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\WorkerAccess\Contracts\WorkerDays;
use App\Modules\WorkerAccess\Data\WorkerDay;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * The day of the person in their start, for a company with the registro de jornada: their marks (PunchDay, the one place
 * the day is written) with the instant of each, so the start can count the hours as they pass, what may come next, the
 * clock of their center and what was agreed for today in it.
 */
final readonly class PunchWorkerDay implements WorkerDays
{
    public function __construct(private Companies $companies, private Roster $roster, private Timezones $timezones, private WorkCenters $centers) {}

    public function of(WorkerIdentity $person): ?WorkerDay
    {
        $entry = $this->companies->current()->allows('attendance') ? $this->roster->find($person->employeeId) : null;

        if ($entry === null) {
            return null;
        }

        $timezone = $this->timezones->forCenter($entry->workCenterId);
        [$marks, $next] = PunchDay::day($entry->id, $timezone);

        return new WorkerDay(
            $this->centers->findActive($entry->workCenterId)->name ?? '',
            array_values($marks->map(function (AttendanceMark $mark): array {
                $at = $mark->marked_at ?? throw new LogicException('A mark has no time.');

                return ['type' => $mark->type->value, 'time' => $at->setTimezone($mark->timezone)->format('H:i'), 'at' => $at->getTimestampMs(), 'evidence' => self::evidence($mark)];
            })->all()),
            array_map(fn (MarkType $type): string => $type->value, $next),
            $timezone,
            self::agreed($entry->id, CarbonImmutable::now($timezone)),
        );
    }

    /** @return array{qr: bool, zone: bool, key: bool} with what the mark was proved: the center's QR, its zone, a key that asked for the face or the fingerprint */
    private static function evidence(AttendanceMark $mark): array
    {
        return [
            'qr' => in_array($mark->method, [MarkMethod::QrAndGeofence, MarkMethod::Qr, MarkMethod::OfflineQr], true),
            // Inside a zone, not only checked against them: a mark outside every zone keeps the method but has no zone.
            'zone' => $mark->zone_id !== null,
            'key' => $mark->credential_id !== null,
        ];
    }

    /** @return array{start: string|null, minutes: int, lunchMinutes: int|null, lunchCountedMinutes: int|null, lunchRule: string|null}|null the minutes agreed for the day, its start time and its lunch apart from them with how much of it counts as worked, if RH set them */
    private static function agreed(string $employeeId, CarbonImmutable $today): ?array
    {
        $schedule = ScheduleTimeline::of([$employeeId])->on($employeeId, $today);
        $minutes = $schedule?->minutes_by_weekday[$today->isoWeekday()] ?? 0;

        if ($minutes === 0) {
            return null;
        }

        $start = $schedule->starts_by_weekday[$today->isoWeekday()] ?? null;

        return [
            'start' => $start === null ? null : sprintf('%02d:%02d', intdiv($start, 60), $start % 60),
            'minutes' => $minutes,
            'lunchMinutes' => $schedule?->lunch_minutes,
            // The rule and the minutes come together or not at all (the database checks it).
            'lunchCountedMinutes' => $schedule?->lunch_rule?->countedMinutes($schedule->lunch_minutes ?? 0),
            'lunchRule' => $schedule?->lunch_rule?->value,
        ];
    }
}
