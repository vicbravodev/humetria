<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Models\CorrectionRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The correction requests read as RH takes them: a person's day (criterio 5.4), however many marks it asks to change.
 */
final class CorrectionDays
{
    /** The day of a request in SQL, as CorrectionRequest::dayDate() reads it: a row written before it was kept has none. */
    public const string DAY = "coalesce(day, (proposed_at at time zone 'America/Mexico_City')::date)";

    /**
     * One row for each person and day with something waiting: the id and the arrival (`created_at`) of the request that has
     * waited longest, and how many `marks` wait.
     *
     * @return Builder<CorrectionRequest>
     */
    public static function waiting(): Builder
    {
        return CorrectionRequest::query()->where('status', CorrectionStatus::Pending)
            ->selectRaw('(array_agg(id order by created_at, id))[1] as id, employee_id, '.self::DAY.' as day, min(created_at) as created_at, count(*) as marks')
            ->groupBy('employee_id')->groupByRaw(self::DAY);
    }

    public static function waitingCount(): int
    {
        return DB::query()->fromSub(self::waiting()->toBase(), 'days')->count();
    }
}
