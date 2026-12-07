<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The weeks a change of a mark touches, by their Monday ('Y-m-d'): those of the mark's old time and its new one, each by the
 * day it belongs to (the start before it; a night that ends on Monday belongs to Sunday's week). What a confirmed week
 * reopens on (ReopenWeeks) and what RH is told before approving (CorrectionPreview).
 */
final class TouchedWeeks
{
    /**
     * @param  list<CarbonImmutable>  $instants  the time the mark had, if it had one, and the time it will have
     * @param  string  $timezone  the zone of the person's center, where their weeks are read
     * @return list<string>
     */
    public static function of(string $employeeId, array $instants, string $timezone): array
    {
        $weeks = [];
        // A start may belong to the shift of the day before or after its date (EffectiveMarks::dayOf): the weeks around it too.
        $window = config()->integer('attendance.shift_start_window_hours');
        $starts = $instants === [] ? [] : self::starts($employeeId, min($instants), max($instants));

        foreach ($instants as $at) {
            $start = array_find($starts, fn (CarbonImmutable $start): bool => $start <= $at);

            foreach (array_filter([$at, $start]) as $instant) {
                $weeks[] = WeekPeriod::containing($instant->subHours($window), $timezone)->start()->toDateString();
                $weeks[] = WeekPeriod::containing($instant, $timezone)->start()->toDateString();
                $weeks[] = WeekPeriod::containing($instant->addHours($window), $timezone)->start()->toDateString();
            }
        }

        return array_values(array_unique($weeks));
    }

    /**
     * The starts that may be the last one at or before any moment of the stretch, latest first, in one query: those inside it
     * and the last one at or before it begins. Replaced ones included: a wider guess only touches a week more.
     *
     * @return list<CarbonImmutable>
     */
    private static function starts(string $employeeId, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $starts = fn (): Builder => AttendanceMark::query()->where('employee_id', $employeeId)->where('type', MarkType::Start);
        $before = $starts()->where('marked_at', '<=', $first->utc())->latest('marked_at')->limit(1)->select('marked_at');

        return array_values(array_filter($starts()->where('marked_at', '<=', $last->utc())
            ->where(fn (Builder $query) => $query->where('marked_at', '>=', $first->utc())->orWhereIn('marked_at', $before))
            ->latest('marked_at')->get(['marked_at'])
            ->map(fn (AttendanceMark $mark): ?CarbonImmutable => $mark->marked_at)->all()));
    }
}
