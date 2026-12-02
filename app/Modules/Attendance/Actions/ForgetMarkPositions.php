<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Support\CompanyPolicy;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The nightly pass (criterios 3.4 and 7.1): the marks received at least their company's `retention_months` ago lose their
 * position (coordinates, precision, distance and zone); their time, type, method, center and correction stay, as evidence
 * (criterio 5.4). The database lets only this UPDATE through, and only once the retention ended
 * (2027_02_19_100000_let_attendance_marks_forget_their_position). In batches; running it again changes nothing. It runs
 * for every company, usable or not: data does not outlive its time because of a bill.
 */
final readonly class ForgetMarkPositions
{
    public function __construct(private Companies $companies) {}

    /**
     * @return int how many marks lost their position.
     */
    public function handle(int $batch = 1000): int // @pest-mutate-ignore: DecrementInteger,IncrementInteger
    {
        $forgotten = 0;
        $tenants = self::located(AttendanceMark::query()->withoutGlobalScopes())->distinct()->orderBy('tenant_id')->get(['tenant_id'])
            ->map(fn (AttendanceMark $mark): string => $mark->tenant_id);

        foreach ($tenants as $tenantId) {
            try {
                Context::scope(function () use ($tenantId, $batch, &$forgotten): void {
                    $this->companies->enter($tenantId);
                    $forgotten += $this->forgetCompany($batch);
                }, ['user_id' => null]);
            } catch (Throwable $failure) {
                // One company's failure never keeps the others' positions from being forgotten.
                report($failure);
            }
        }

        Log::info('attendance.positions_forgotten', ['count' => $forgotten]);

        return $forgotten;
    }

    private function forgetCompany(int $batch): int
    {
        $limit = now()->subMonthsNoOverflow(CompanyPolicy::current()->retention_months);
        $forgotten = 0;

        do {
            $ids = self::located(AttendanceMark::query())->where('created_at', '<=', $limit)->limit($batch)->pluck('id');
            $cleared = AttendanceMark::query()->whereIn('id', $ids)->update(array_fill_keys(self::position(), null));
            $forgotten += $cleared;
        } while ($cleared === $batch);

        return $forgotten;
    }

    /** @return list<string> the columns of a mark's position (criterio 3.4). */
    private static function position(): array
    {
        return ['latitude', 'longitude', 'accuracy_m', 'distance_m', 'zone_id'];
    }

    /**
     * The marks that still have some part of their position: the partial index's own condition.
     *
     * @param  Builder<AttendanceMark>  $query
     * @return Builder<AttendanceMark>
     */
    private static function located(Builder $query): Builder
    {
        return $query->where(function (Builder $located): void {
            foreach (self::position() as $column) {
                $located->orWhereNotNull($column);
            }
        });
    }
}
