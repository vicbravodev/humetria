<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Modules\Attendance\Enums\LunchRule;
use App\Modules\Attendance\Enums\ShiftType;
use App\Modules\Attendance\Enums\WorkMode;
use App\Modules\Attendance\Exceptions\EmployeeNotAvailable;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Exceptions\ScheduleStartLocked;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Tenancy\Contracts\Timezones;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The same agreed weekly schedule for several people of the company at once (SaveSchedule for each): all or none. Someone
 * who is not of the company, or unknown, fails the whole batch the same way, so a stranger's id says nothing.
 */
final readonly class SaveSchedules
{
    public function __construct(private Roster $roster, private SaveSchedule $save, private Timezones $timezones) {}

    /**
     * @param  list<string>  $employeeIds
     * @param  array<int, int>  $minutesByWeekday  minutes agreed by ISO weekday, 1 Monday to 7 Sunday
     * @param  array<int, int|null>|null  $startsByWeekday  the minute of the day each ISO weekday starts; null for none
     * @param  CarbonImmutable|null  $validFrom  the first day it applies; null for today in the company's zone
     * @param  int|null  $userId  who sets it; null for the system (the demo)
     * @param  int|null  $lunchMinutes  the minutes of lunch of each working day, apart from the minutes of work; null for none set
     * @param  LunchRule|null  $lunchRule  how that lunch counts; a continuous day when none comes
     * @return list<RosterEntry> the people saved, in the order given
     *
     * @throws EmployeeNotAvailable when any of them is not of the company
     * @throws ScheduleStartLocked when the date falls in a week one of them already confirmed or disputed: nobody is changed
     * @throws OwnRecordRefused when one of them is the one who sets it: nobody is changed
     */
    public function handle(array $employeeIds, ShiftType $shiftType, WorkMode $workMode, array $minutesByWeekday, ?array $startsByWeekday = null, ?CarbonImmutable $validFrom = null, ?int $userId = null, ?int $lunchMinutes = null, ?LunchRule $lunchRule = null): array
    {
        $found = $this->roster->findMany($employeeIds);
        $people = array_map(fn (string $id): RosterEntry => $found[$id] ?? throw new EmployeeNotAvailable, $employeeIds);

        // One date for all: a batch that crosses midnight must not split its people in two days.
        $validFrom ??= CarbonImmutable::now($this->timezones->forTenant());

        // ponytail: one save per person, at most 100 of them; a single upsert if batches ever grow.
        DB::transaction(function () use ($people, $shiftType, $workMode, $minutesByWeekday, $startsByWeekday, $validFrom, $userId, $lunchMinutes, $lunchRule): void {
            foreach ($people as $person) {
                $this->save->handle($person->id, $shiftType, $workMode, $minutesByWeekday, $startsByWeekday, $validFrom, $userId, $lunchMinutes, $lunchRule);
            }
        });

        Log::info('attendance.schedules_saved', ['people' => count($people)]);

        return $people;
    }
}
