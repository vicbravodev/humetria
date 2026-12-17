<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Organization\Data\RosterQuery;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use App\Modules\WorkerAccess\Data\CredentialCounts;
use Carbon\CarbonImmutable;

/**
 * How far the company is from the first mark, for RH's «Puesta en marcha»: a person marks once their center has a zone
 * (and, when the policy asks for the QR on site, a screen that shows the code), they have a schedule and they linked their
 * phone, and the policy was reviewed; each person's CURP, which the record for the authority asks. A center in the field needs no zone nor screen. The registro is mandatory from 1 January 2027 (LFT art. 132-XXXIV). Only counts and
 * a few names: never a position, a device or an email. Six queries, whatever the number of centers or people.
 */
final readonly class SetupProgress
{
    /** The day the registro de jornada becomes mandatory. */
    public const string DEADLINE = '2027-01-01';

    /** What a card names of what is pending: the rest is a count. */
    private const int SAMPLE = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const int LISTED = 5; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private Roster $roster, private WorkerCredentials $credentials, private Timezones $timezones, private IdentityDocuments $identity) {}

    /**
     * @param  array<string, string>  $names  the centers in use, by id, by name
     * @param  array<string, list<string>>  $byCenter  the active people of each center in use, by center id
     * @return array<string, mixed>
     */
    public function of(array $names, array $byCenter): array
    {
        $policy = CompanyPolicy::current();
        $zones = $this->smallestZones();
        $screens = $this->activeScreens();
        $modes = AttendanceCenterMode::query()->get()->keyBy('work_center_id')->all();
        $people = array_merge([], ...array_values($byCenter));
        $scheduled = array_flip(AttendanceSchedule::query()->among('employee_id', $people)->startedBy(CarbonImmutable::now($this->timezones->forTenant())->toDateString())->get(['employee_id'])->map(fn (AttendanceSchedule $schedule): string => $schedule->employee_id)->all());
        $linked = array_filter($this->credentials->countsByEmployee($people), fn (CredentialCounts $keys): bool => $keys->active > 0);

        $pending = [];
        $findings = [];
        foreach ($names as $id => $name) {
            // A center in the field needs neither: its people mark from their phone wherever they are. The screen, by the
            // center's rules (criterio 4.1).
            $rules = CenterPolicy::merge($policy, $modes[$id] ?? null);
            $needs = ($modes[$id] ?? null)?->mode === CenterMode::Field ? [] : array_values(array_filter([
                isset($zones[$id]) ? null : 'zone',
                ($rules->require_qr_onsite || $rules->require_qr_breaks) && ! isset($screens[$id]) ? 'screen' : null,
            ]));

            if ($needs !== []) {
                $pending[] = ['id' => $id, 'name' => $name, 'needs' => $needs];
            }

            if (isset($zones[$id]) && $zones[$id]['radius'] < $policy->max_accuracy_m) {
                $findings[] = ['center' => ['id' => $id, 'name' => $name], 'zone' => $zones[$id]['name'], 'radius' => $zones[$id]['radius'], 'tolerance' => $policy->max_accuracy_m];
            }
        }

        $unscheduled = array_values(array_filter($people, fn (string $id): bool => ! isset($scheduled[$id])));
        // The record for the authority names each person by their CURP (Disposiciones de la STPS, Cuarta III).
        $withoutCurp = $this->identity->withoutCurp($people);

        return [
            'deadline' => self::DEADLINE,
            'daysLeft' => $this->daysLeft(),
            'requiresQr' => $policy->require_qr_onsite || $policy->require_qr_breaks,
            'centers' => ['done' => count($names) - count($pending), 'total' => count($names), 'pending' => array_slice($pending, 0, self::LISTED)],
            'schedules' => ['done' => count($people) - count($unscheduled), 'total' => count($people), 'pending' => $this->names($unscheduled)],
            'devices' => ['done' => count($linked), 'total' => count($people)],
            'identity' => ['done' => count($people) - count($withoutCurp), 'total' => count($people), 'pending' => $this->names($withoutCurp), ...$this->due(count($people))],
            'policy' => ['done' => $policy->exists ? 1 : 0, 'total' => 1],
            'findings' => array_slice($findings, 0, self::LISTED),
        ];
    }

    /** Whole days from today (in the company's time zone) to the deadline; none once it has come. */
    private function daysLeft(): int
    {
        return $this->daysTo(self::DEADLINE);
    }

    /**
     * The day the company's record must be complete by its size (ImplementationCalendar), and the days left to it; none
     * for a micro company, which the calendar gives no day.
     *
     * @return array{due: string|null, daysToDue: int|null}
     */
    private function due(int $people): array
    {
        $due = ImplementationCalendar::dueFor($people);

        return ['due' => $due, 'daysToDue' => $due === null ? null : $this->daysTo($due)];
    }

    private function daysTo(string $day): int
    {
        $zone = $this->timezones->forTenant();

        return max(0, (int) CarbonImmutable::now($zone)->startOfDay()->diffInDays(CarbonImmutable::parse($day, $zone)));
    }

    /**
     * Each center's smallest zone, with its name, for the centers that have one.
     *
     * @return array<string, array{name: string, radius: int}>
     */
    private function smallestZones(): array
    {
        $smallest = [];
        $rows = AttendanceZone::query()->toBase()->selectRaw('distinct on (work_center_id) work_center_id, name, radius_m')
            ->orderBy('work_center_id')->orderBy('radius_m')->orderBy('name')->get();

        foreach ($rows as $row) {
            if (is_string($row->work_center_id) && is_string($row->name) && is_int($row->radius_m)) {
                $smallest[$row->work_center_id] = ['name' => $row->name, 'radius' => $row->radius_m];
            }
        }

        return $smallest;
    }

    /**
     * The centers with a screen that shows the code (seen at least once, not revoked), as the center page counts them.
     *
     * @return array<string, true>
     */
    private function activeScreens(): array
    {
        $screens = [];
        foreach (KioskDevice::query()->toBase()->whereNotNull('last_seen_at')->whereNull('revoked_at')->distinct()->pluck('work_center_id') as $center) {
            if (is_string($center)) {
                $screens[$center] = true;
            }
        }

        return $screens;
    }

    /**
     * A few of the people given, by name.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function names(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return array_values(array_map(fn (RosterEntry $person): string => $person->name, $this->roster->page(new RosterQuery(employeeIds: $ids), self::SAMPLE)->items()));
    }
}
