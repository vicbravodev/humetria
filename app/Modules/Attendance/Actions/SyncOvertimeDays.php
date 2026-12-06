<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Modules\Attendance\Enums\OvertimeStatus;
use App\Modules\Attendance\Models\OvertimeDay;
use App\Modules\Attendance\Support\MarkLock;
use App\Modules\Attendance\Support\OvertimeStates;
use App\Modules\Attendance\Support\OvertimeWeeks;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Brings the days with overtime of some people (criterio 2.10) up to their marks, week by week: a new day is kept, one whose
 * minutes or decision changed is updated, one left with no overtime goes (its decisions stay). Everyone given is synced,
 * whatever their center asks: who is shown is read later (OvertimeRules).
 *
 * All the weeks are read at once; a week whose rows differ is written in a transaction of its own, under the lock of the
 * person's marks (MarkLock) and counted again inside it, so a correction committed meanwhile is never overwritten with
 * minutes read before it. One transaction per person and week: the lock is the one a mark takes, never held a whole history.
 */
final readonly class SyncOvertimeDays
{
    public function __construct(private CurrentTenant $tenant) {}

    /**
     * @param  list<string>  $employeeIds
     * @param  CarbonImmutable  $from  any day of the first week (its date only)
     * @param  CarbonImmutable|null  $to  any day of the last week; null, the current one
     */
    public function handle(array $employeeIds, CarbonImmutable $from, ?CarbonImmutable $to = null): void
    {
        $to ??= CarbonImmutable::now();
        $first = CarbonImmutable::parse($from->toDateString())->startOfWeek(CarbonInterface::MONDAY);
        $last = CarbonImmutable::parse($to->toDateString())->endOfWeek(CarbonInterface::SUNDAY);
        $states = OvertimeStates::of(OvertimeWeeks::of($employeeIds, $first, $last));
        $rows = $this->rows(array_keys($states), $first, $last);
        $changes = ['created' => 0, 'updated' => 0, 'deleted' => 0];

        foreach ($states as $employeeId => $days) {
            for ($monday = $first; $monday <= $last; $monday = $monday->addWeek()) {
                $week = $monday->toDateString();

                if (self::shape(self::ofWeek($days, $monday)) !== self::shape($rows[$employeeId][$week] ?? [])) {
                    foreach ($this->write($employeeId, $monday) as $change => $count) {
                        $changes[$change] += $count;
                    }
                }
            }
        }

        if (array_sum($changes) > 0) {
            Log::info('attendance.overtime_synced', ['employees' => count($states), ...$changes]);
        }
    }

    /**
     * Counts the person's week again under the lock of their marks and leaves its rows as it says.
     *
     * @return array{created: int, updated: int, deleted: int}
     */
    private function write(string $employeeId, CarbonImmutable $monday): array
    {
        return DB::transaction(function () use ($employeeId, $monday): array {
            MarkLock::of($employeeId);
            $days = OvertimeStates::of(OvertimeWeeks::of([$employeeId], $monday, $monday))[$employeeId] ?? [];
            $rows = $this->rows([$employeeId], $monday, $monday->addDays(6))[$employeeId][$monday->toDateString()] ?? [];
            $gone = array_diff_key($rows, $days);
            $changes = ['created' => 0, 'updated' => 0, 'deleted' => count($gone)];

            if ($gone !== []) {
                OvertimeDay::query()->whereKey(array_values(array_map(fn (OvertimeDay $row): string => $row->id, $gone)))->delete();
            }

            foreach ($days as $date => $day) {
                $row = $rows[$date] ?? new OvertimeDay(['tenant_id' => $this->tenant->id(), 'employee_id' => $employeeId, 'date' => $date]);
                $changes[$row->exists ? 'updated' : 'created'] += $row->fill(['minutes' => $day['minutes'], 'status' => $day['status']])->isDirty() ? 1 : 0;
                $row->save();
            }

            return $changes;
        });
    }

    /**
     * The rows of these people between two dates, by employee id, then the Monday of their week, then their date.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, array<string, array<string, OvertimeDay>>>
     */
    private function rows(array $employeeIds, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $rows = [];

        if ($employeeIds === []) {
            return $rows;
        }

        foreach (OvertimeDay::query()->among('employee_id', $employeeIds)->whereBetween('date', [$first->toDateString(), $last->toDateString()])->get() as $row) {
            $rows[$row->employee_id][CarbonImmutable::parse($row->date)->startOfWeek(CarbonInterface::MONDAY)->toDateString()][$row->date] = $row;
        }

        return $rows;
    }

    /**
     * @param  array<string, array{status: OvertimeStatus, reason: string|null, minutes: int}>  $days
     * @return array<string, array{status: OvertimeStatus, reason: string|null, minutes: int}>
     */
    private static function ofWeek(array $days, CarbonImmutable $monday): array
    {
        $start = $monday->toDateString();
        $end = $monday->addDays(6)->toDateString();

        return array_filter($days, fn (string $date): bool => $date >= $start && $date <= $end, ARRAY_FILTER_USE_KEY);
    }

    /**
     * What a week's rows must say, to compare the live days with the kept ones: minutes and status by date.
     *
     * @param  array<string, array{status: OvertimeStatus, reason: string|null, minutes: int}|OvertimeDay>  $days
     * @return array<string, array{int, OvertimeStatus}>
     */
    private static function shape(array $days): array
    {
        $shape = array_map(fn (array|OvertimeDay $day): array => $day instanceof OvertimeDay ? [$day->minutes, $day->status] : [$day['minutes'], $day['status']], $days);
        ksort($shape);

        return $shape;
    }
}
