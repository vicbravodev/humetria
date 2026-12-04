<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Models\CorrectionRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The correction requests read as RH takes them: a person's day (criterio 5.4), however many marks it asks to change. A day
 * with something waiting is pending; else, with something approved, approved (in part when something was rejected too); else
 * rejected.
 */
final class CorrectionDays
{
    /** The day of a request in SQL, as CorrectionRequest::dayDate() reads it (CorrectionRequest::UNDATED_ZONE for a row with none). */
    public const string DAY = "coalesce(day, (proposed_at at time zone 'America/Mexico_City')::date)";

    /**
     * One row for each person and day of the tab: `id`, the request that has waited longest (of those pending, in a day with
     * any), `since`, when it arrived, `employee_id`, `day` and `marks`, how many it holds.
     */
    public static function inTab(CorrectionStatus $tab): Builder
    {
        return DB::query()->fromSub(self::all(), 'days')->where('tab', $tab->value);
    }

    /**
     * How many days there are in each tab that has any.
     *
     * @return array<string, int>
     */
    public static function counts(): array
    {
        $counts = [];

        foreach (DB::query()->fromSub(self::all(), 'days')->selectRaw('tab, count(*) as total')->groupBy('tab')->pluck('total', 'tab') as $tab => $total) {
            $counts[(string) $tab] = is_int($total) ? $total : 0;
        }

        return $counts;
    }

    /**
     * A row of inTab(), typed.
     *
     * @return array{id: string, employeeId: string, day: string, since: CarbonImmutable, marks: int}
     */
    public static function row(mixed $row): array
    {
        if (! is_object($row) || ! is_string($row->id ?? null) || ! is_string($row->employee_id ?? null) || ! is_string($row->day ?? null) || ! is_string($row->since ?? null) || ! is_int($row->marks ?? null)) {
            throw new LogicException('Not a row of a day of corrections.');
        }

        return ['id' => $row->id, 'employeeId' => $row->employee_id, 'day' => $row->day, 'since' => CarbonImmutable::parse($row->since), 'marks' => $row->marks];
    }

    private static function all(): Builder
    {
        $requests = CorrectionRequest::query()->toBase()->select(['id', 'employee_id', 'status', 'created_at', 'proposed_at'])->selectRaw(self::DAY.' as work_day');
        $pending = [CorrectionStatus::Pending->value];

        return DB::query()->fromSub($requests, 'requests')
            ->select(['employee_id', 'work_day as day'])
            ->selectRaw('(array_agg(id order by (status = ?) desc, created_at, proposed_at, id))[1] as id', $pending)
            ->selectRaw('coalesce(min(created_at) filter (where status = ?), min(created_at)) as since', $pending)
            ->selectRaw('case when count(*) filter (where status = ?) > 0 then ? when count(*) filter (where status = ?) > 0 then ? else ? end as tab', [...$pending, ...$pending, CorrectionStatus::Approved->value, CorrectionStatus::Approved->value, CorrectionStatus::Rejected->value])
            ->selectRaw('coalesce(nullif(count(*) filter (where status = ?), 0), count(*)) as marks', $pending)
            ->groupBy('employee_id', 'work_day');
    }
}
