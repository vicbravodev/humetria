<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\OvertimeStatus;
use App\Modules\Attendance\Models\OvertimeDecision;

/**
 * Where each day with overtime stands (criterio 2.10): a decision keeps the minutes it decided, so it applies only while
 * they are the day's. The one in force is the last by `seq` of the day's current minutes: a correction that changes them
 * leaves the day pending, and one that brings them back to minutes already decided applies that decision again.
 */
final class OvertimeStates
{
    /**
     * @param  array<string, array<string, int>>  $minutes  the live minutes (OvertimeWeeks), by employee id then date
     * @return array<string, array<string, array{status: OvertimeStatus, reason: string|null, minutes: int}>> the same keys
     */
    public static function of(array $minutes): array
    {
        $dates = array_keys(array_merge([], ...array_values($minutes)));
        $decided = [];

        if ($dates !== []) {
            $decisions = OvertimeDecision::query()->among('employee_id', array_map(strval(...), array_keys($minutes)))
                ->whereRaw('date = any(?::date[])', ['{'.implode(',', $dates).'}'])
                ->orderBy('seq')
                ->get(['employee_id', 'date', 'minutes', 'decision', 'reason']);

            // In order of seq: the last of the same minutes stays.
            foreach ($decisions as $decision) {
                $decided[$decision->employee_id][$decision->date][$decision->minutes] = $decision;
            }
        }

        $states = [];

        foreach ($minutes as $employeeId => $days) {
            $states[$employeeId] = [];

            foreach ($days as $date => $day) {
                $decision = $decided[$employeeId][$date][$day] ?? null;
                $states[$employeeId][$date] = ['status' => $decision?->decision->status() ?? OvertimeStatus::Pending, 'reason' => $decision?->reason, 'minutes' => $day];
            }
        }

        return $states;
    }
}
