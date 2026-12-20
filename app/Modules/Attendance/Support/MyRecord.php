<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Actions\BuildAuthorityReport;
use App\Modules\Attendance\Data\AuthorityRow;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterProfile;
use App\Support\PrintedDocument;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * «Mi registro» (Disposiciones de la STPS, Séptima V and Sexta): a person's own record of the working day as a PDF, as the
 * authority reads it (AuthorityPdf), for this week, last month or the last 12 months in the zone of their center. One part
 * for each center they worked in, each with its own employer registration; their current center's when they worked in none.
 * Laid out at once: one person's year is short. Never a position nor a device.
 */
final readonly class MyRecord
{
    /** The periods «Mi registro» offers. */
    public const array PERIODS = ['week', 'last_month', 'year'];

    public function __construct(private BuildAuthorityReport $report, private Roster $roster, private WorkCenters $workCenters, private Timezones $timezones) {}

    /**
     * The PDF of `$employeeId`'s record for `$period`, and how many centers it covers; null for a person not of the company.
     *
     * @param  value-of<self::PERIODS>  $period
     * @return array{bytes: string, filename: string, centers: int}|null
     */
    public function render(string $employeeId, string $period): ?array
    {
        $person = $this->roster->find($employeeId);

        if ($person === null) {
            return null;
        }

        $zone = $this->timezones->forCenter($person->workCenterId);
        [$from, $to] = self::period($period, CarbonImmutable::now($zone));
        $sections = $this->sections($employeeId, $person->workCenterId, $from, $to);
        $now = CarbonImmutable::now($zone);
        $file = AuthorityPdf::render($sections, $from, $to, [
            'folio' => PrintedDocument::folio('AST', (string) Str::uuid(), $now),
            'generatedAt' => $now->format('d/m/Y H:i'),
            'generatedBy' => $person->name,
            'timezone' => $this->timezones->label($zone),
            'digest' => self::digest($sections, $from, $to),
            'empty' => 'No tiene jornada registrada en este centro en el periodo.',
        ]);

        return ['bytes' => $file['bytes'], 'filename' => "mi-registro-{$from->toDateString()}-al-{$to->toDateString()}.pdf", 'centers' => count($sections)];
    }

    /**
     * What «Mi registro» offers on `$today`, each period with what it covers: «Del 8 al 14 de febrero», «Enero de 2027».
     *
     * @return list<array{value: value-of<self::PERIODS>, label: string, hint: string}>
     */
    public static function choices(CarbonImmutable $today): array
    {
        [$monday, $sunday] = self::period('week', $today);
        [$month] = self::period('last_month', $today);
        $day = fn (CarbonImmutable $date): string => $date->settings(['locale' => 'es'])->translatedFormat('j \\d\\e F');

        return [
            ['value' => 'week', 'label' => 'Esta semana', 'hint' => $monday->month === $sunday->month
                ? "Del {$monday->day} al {$day($sunday)}"
                : "Del {$day($monday)} al {$day($sunday)}"],
            ['value' => 'last_month', 'label' => 'El mes pasado', 'hint' => ucfirst($month->settings(['locale' => 'es'])->translatedFormat('F \\d\\e Y'))],
            ['value' => 'year', 'label' => 'Los últimos 12 meses', 'hint' => 'Hasta 12 meses atrás'],
        ];
    }

    /**
     * Its first and last local dates: the week of today (Monday to Sunday), the whole month before this one, or the 12 months
     * that end today.
     *
     * @param  value-of<self::PERIODS>  $period
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public static function period(string $period, CarbonImmutable $today): array
    {
        $today = $today->startOfDay();

        return match ($period) {
            'week' => [$today->startOfWeek(CarbonImmutable::MONDAY), $today->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay()],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            default => [$today->subYearNoOverflow()->addDay(), $today],
        };
    }

    /**
     * The centers the person marked in during the period, in the order they first did, each with its rows; their current
     * center's (with what it says of a period with nothing) when there are none.
     *
     * @return list<array{employer: WorkCenterProfile, rows: list<AuthorityRow>}>
     */
    private function sections(string $employeeId, string $currentCenterId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $centers = AttendanceMark::query()->where('employee_id', $employeeId)
            // Two days wider on each side: a start may belong to the shift of the day before or after its date.
            ->whereBetween('marked_at', [CarbonImmutable::parse($from->toDateString(), 'UTC')->subDays(2), CarbonImmutable::parse($to->toDateString(), 'UTC')->addDays(3)])
            ->orderBy('marked_at')->pluck('work_center_id')->all();
        $centers = array_values(array_unique([...array_filter($centers, is_string(...)), $currentCenterId]));
        $sections = [];

        foreach ($centers as $centerId) {
            $rows = array_values($this->report->rowsOf([$employeeId], $centerId, $from, $to, identified: true)->all());
            $employer = $this->workCenters->profile($centerId);

            if ($employer !== null && ($rows !== [] || $centerId === $currentCenterId)) {
                $sections[] = ['employer' => $employer, 'rows' => $rows];
            }
        }

        // The current center goes last when it only says the period is empty, and only if no other center had a day.
        $worked = array_values(array_filter($sections, fn (array $section): bool => $section['rows'] !== []));

        return $worked === [] ? array_slice($sections, 0, 1) : $worked;
    }

    /**
     * The sha256 of the same record downloaded as JSON, one center after the other.
     *
     * @param  list<array{employer: WorkCenterProfile, rows: list<AuthorityRow>}>  $sections
     */
    private static function digest(array $sections, CarbonImmutable $from, CarbonImmutable $to): string
    {
        $json = fopen('php://temp', 'w+b') ?: throw new RuntimeException('No memory for the digest.');

        foreach ($sections as $section) {
            AuthorityJson::write($section['rows'], $json, $section['employer'], $from, $to);
        }

        rewind($json);
        $hash = hash_init('sha256');
        hash_update_stream($hash, $json);
        fclose($json);

        return hash_final($hash);
    }
}
