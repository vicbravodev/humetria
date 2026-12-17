<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Data\AuthorityRow;
use App\Modules\Tenancy\Data\WorkCenterProfile;
use Carbon\CarbonImmutable;

/**
 * The report for the authority as a file another system loads (Disposiciones de la STPS, Séptima V): the employer (legal
 * name, RFC, employer registration), the center, the period and one entry per person-day with the same data as the CSV;
 * what is missing is null, never an empty text. Written entry by entry as they come, never held whole. Never where a mark
 * was taken nor the device.
 */
final class AuthorityJson
{
    public const string FORMAT = 'registro-jornada/1';

    private const int FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /**
     * @param  iterable<AuthorityRow>  $rows
     * @param  resource  $out
     * @return int the entries written
     */
    public static function write(iterable $rows, $out, WorkCenterProfile $employer, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $head = json_encode([
            'format' => self::FORMAT,
            'employer' => ['legalName' => $employer->legalName, 'rfc' => $employer->rfc, 'employerRegistration' => $employer->employerRegistration],
            'workCenter' => ['name' => $employer->name, 'address' => $employer->address],
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ], self::FLAGS);
        fwrite($out, substr($head, 0, -1).',"days":[');
        $count = 0;

        foreach ($rows as $row) {
            fwrite($out, ($count === 0 ? '' : ',').json_encode(self::day($row), self::FLAGS));
            $count++;
        }

        fwrite($out, ']}');

        return $count;
    }

    /**
     * @return array<string, mixed>
     */
    private static function day(AuthorityRow $row): array
    {
        return [
            'person' => ['name' => $row->personName, 'curp' => $row->curp === '' ? null : $row->curp, 'jobTitle' => $row->jobTitle],
            'date' => $row->localDate,
            'start' => $row->start,
            'end' => $row->end,
            'endDate' => $row->endDate,
            'timezone' => $row->timezone === '' ? null : $row->timezone,
            'breakMinutes' => $row->breakMinutes,
            'workedMinutes' => $row->workedMinutes,
            'ordinaryMinutes' => $row->ordinaryMinutes,
            'doubleMinutes' => $row->doubleMinutes,
            'tripleMinutes' => $row->tripleMinutes,
            'restDayMinutes' => $row->restDayMinutes,
            'evidence' => $row->evidence === '' ? null : $row->evidence,
            'corrections' => $row->corrections,
            'confirmation' => $row->confirmation === '' ? null : $row->confirmation,
            'weekDigest' => $row->weekDigest === '' ? null : $row->weekDigest,
            'flags' => $row->flags,
            'absence' => $row->absence,
            'offlineReviews' => $row->reviews,
            'overtimeApproval' => $row->overtimeApproval,
        ];
    }
}
