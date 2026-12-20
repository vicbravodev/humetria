<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Data;

/**
 * One day of one person in the report for the authority (criterio 6.1): local dates and times, the minutes as criterio 2.9
 * splits them, the weakest evidence of its marks, its corrections with their reason and the answer to its week. Never
 * where a mark was taken (only, in its flags, the center a visit was made at), nor the device.
 */
final readonly class AuthorityRow
{
    /**
     * @param  string  $localDate  the local date of the day's start, Y-m-d
     * @param  string|null  $start  local H:i of its start; null when its first mark is not one
     * @param  string|null  $end  local H:i of its end; null when the day has none
     * @param  string|null  $endDate  the local date of its end (a night ends the next day), Y-m-d
     * @param  string  $evidence  Fuerte, Media, Básica or Corregida
     * @param  list<string>  $corrections  «hora corregida: <motivo>» or «marca agregada: <motivo>», one per correction
     * @param  string  $confirmation  confirmado, objetada or sin confirmar
     * @param  string  $weekDigest  the version of the week the person confirmed; empty unless confirmed
     * @param  list<string>  $flags  what an inspector should notice, in plain Spanish
     * @param  int|null  $lateMinutes  past the start time and the tolerance of the person's base center; null with no start time. Informational: not a flag
     */
    public function __construct(
        public string $employeeId,
        public string $personName,
        public string $jobTitle,
        public string $localDate,
        public ?string $start,
        public ?string $end,
        public ?string $endDate,
        public int $breakMinutes,
        public int $workedMinutes,
        public int $ordinaryMinutes,
        public int $doubleMinutes,
        public int $tripleMinutes,
        public int $restDayMinutes,
        public string $evidence,
        public array $corrections,
        public string $confirmation,
        public string $weekDigest,
        public array $flags,
        public ?int $lateMinutes = null,
        /** The zone of the day's marks with their offset, «UTC−07:00 a UTC−08:00 · America/Tijuana» across a change of time; empty with no marks. */
        public string $timezone = '',
        /** Away that day with approved vacations or a leave, never its type (C-22); null when not. */
        public ?string $absence = null,
        /** @var list<array{id: string, type: string, date: string, time: string}> the day's marks in force, local, for RH to correct one: never in the CSV */
        public array $marks = [],
        /** @var list<array{time: string, decision: string, reviewer: string, reviewedAt: string}> who reviewed each of the day's marks made without a connection, what they decided (verified or incorrect) and when (local Y-m-d H:i), in order of the marks; the mark's own time. Never their note */
        public array $reviews = [],
        /** Where the day's overtime stands when the person's base center asks to authorize it today (criterio 2.10): pending, authorized or not_authorized; null when it is not asked or the day has none to decide. Never RH's reason */
        public ?string $overtimeApproval = null,
        /** @var list<array{change: string, requested: bool, reason: string}> the parts of each of `corrections`, in the same order, for the screen: never in the CSV */
        public array $changes = [],
        /** The person's CURP (Disposiciones de la STPS, Cuarta III); empty while the company has not recorded it. */
        public string $curp = '',
    ) {}
}
