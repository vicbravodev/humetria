<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Contracts\OvertimeAuthorization;
use App\Modules\Attendance\Enums\OvertimeStatus;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\OvertimeDay;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who is held to authorize their overtime (criterio 2.10): whoever's base center asks it today (4.1, 4.2; BaseRules), the
 * company's rule or, while it lets its centers change it, the center's own. Leavers included: their days are still RH's.
 */
final class OvertimeRules implements OvertimeAuthorization
{
    public function required(): bool
    {
        return self::anyRequires();
    }

    /**
     * Whether the company or any center asks it: only then are the days with overtime kept and shown. Read from the
     * database each time: a save in between may change it.
     *
     * @phpstan-impure
     */
    public static function anyRequires(): bool
    {
        $company = CompanyPolicy::current();

        return $company->overtime_requires_authorization
            || ($company->centers_may_override && AttendanceCenterMode::query()->where('overtime_requires_authorization', true)->exists());
    }

    /**
     * Of these people, those whose base center asks it today.
     *
     * @param  list<string>  $employeeIds
     * @return list<string>
     */
    public static function requiring(array $employeeIds): array
    {
        $bases = array_map(fn (RosterEntry $person): string => $person->workCenterId, resolve(Roster::class)->findMany($employeeIds));

        return array_keys(array_filter(BaseRules::of($bases), fn (AttendancePolicy $rules): bool => $rules->overtime_requires_authorization));
    }

    /**
     * The days with overtime of whoever's base center asks it today: what the queue's tabs, Pendientes and Humi read. With
     * no center's own rule in force it is the company's rule for everyone, and the roster is not read.
     * ponytail: with own rules it filters by the ids of the roster in memory; if that weighs, keep the base center in the row.
     *
     * @return Builder<OvertimeDay>
     */
    public static function days(): Builder
    {
        $company = CompanyPolicy::current();

        if (! $company->centers_may_override || ! AttendanceCenterMode::query()->whereNotNull('overtime_requires_authorization')->exists()) {
            return $company->overtime_requires_authorization ? OvertimeDay::query() : OvertimeDay::query()->whereRaw('false');
        }

        $people = array_values(OvertimeDay::query()->distinct()->get(['employee_id'])->map(fn (OvertimeDay $day): string => $day->employee_id)->all());

        return OvertimeDay::query()->among('employee_id', self::requiring($people));
    }

    /**
     * Of those days, the ones that wait for a decision: what Pendientes and Humi count.
     *
     * @return Builder<OvertimeDay>
     */
    public static function waiting(): Builder
    {
        return self::days()->where('status', OvertimeStatus::Pending->value);
    }
}
