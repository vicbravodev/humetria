<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\OvertimeStatus;
use App\Modules\Attendance\Models\AttendanceOfflineMark;
use App\Modules\Attendance\Models\OvertimeDay;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What Asistencia leaves in Pendientes for whoever manages it: the days with corrections to answer (one row a person and day) and the marks made without
 * a connection that nobody reviewed yet, the one that has waited longest first, with who and their work center. Never the
 * reason a person wrote, a position nor a device. The days with overtime to authorize (criterio 2.10) are a single row, «N días
 * de horas extra por autorizar», since the oldest, that opens their queue: one a day would hide the rest.
 */
final readonly class AttendancePendingWork implements PendingWork
{
    public function __construct(private Roster $roster, private WorkCenters $centers, private Timezones $zones, private Companies $companies) {}

    public function module(): string
    {
        return 'attendance';
    }

    public function appliesTo(User $user): bool
    {
        // Who may resolve it and open the page it links to (RoutePermissions), never a row that answers 403.
        return $user->can('view-attendance') && $user->can('manage-attendance');
    }

    public function count(User $user): int
    {
        if (! $this->appliesTo($user)) {
            return 0;
        }

        $days = CorrectionDays::inTab(CorrectionStatus::Pending)->select('id');

        return DB::query()->fromSub($days->unionAll(OfflineMarkPages::pending()->toBase()->select('id')), 'pending')->count()
            + (self::overtimeWaiting()->exists() ? 1 : 0);
    }

    public function items(User $user, int $limit): array
    {
        if (! $this->appliesTo($user)) {
            return [];
        }

        $corrections = array_values(array_map(CorrectionDays::row(...), CorrectionDays::inTab(CorrectionStatus::Pending)->orderBy('since')->orderBy('id')->limit($limit)->get()->all()));
        $marks = OfflineMarkPages::pending()->orderBy('received_at')->orderBy('id')->limit($limit)->get();
        $people = $this->roster->findMany(array_values(array_unique([...array_column($corrections, 'employeeId'), ...$marks->map(fn (AttendanceOfflineMark $mark): string => $mark->employee_id)->all()])));
        $centers = array_column(array_map(fn (WorkCenterSummary $center): array => ['id' => $center->id, 'name' => $center->name], $this->centers->all()), 'name', 'id');
        $slug = $this->companies->current()->slug;
        // The company's own zone for the day each one arrived (Asistencia reads zones from Tenancy, never the display one).
        $company = $this->zones->forTenant();
        $item = fn (string $employeeId, string $title, CarbonImmutable $since, array $query): array => [$since, new PendingItem(
            'attendance',
            $title,
            ($people[$employeeId] ?? null)?->name,
            $centers[($people[$employeeId] ?? null)->workCenterId ?? ''] ?? null,
            $since->setTimezone($company)->toDateString(),
            null,
            route('tenant.attendance.corrections.index', ['tenant' => $slug, ...$query], absolute: false),
            'Revisar',
        )];
        $rows = [
            ...array_map(fn (array $day): array => $item(
                $day['employeeId'],
                'Corrección del '.str_replace('.', '', CarbonImmutable::parse($day['day'])->isoFormat('D MMM')).' · '.trans_choice('{1} :count marca|[2,*] :count marcas', $day['marks']),
                $day['since'],
                ['status' => 'pending', 'request' => $day['id']],
            ), $corrections),
            ...$marks->map(fn (AttendanceOfflineMark $mark): array => $item($mark->employee_id, 'Marca sin conexión por revisar', $mark->received_at, ['status' => 'offline', 'request' => $mark->mark_id]))->all(),
        ];
        $waiting = self::overtimeWaiting();
        $oldest = (clone $waiting)->orderBy('date')->first();

        if ($oldest !== null) {
            $rows[] = [CarbonImmutable::parse($oldest->date, $company), new PendingItem(
                'attendance',
                trans_choice('{1} :count día de horas extra por autorizar|[2,*] :count días de horas extra por autorizar', $waiting->count()),
                null,
                null,
                $oldest->date,
                null,
                route('tenant.attendance.overtime.index', ['tenant' => $slug], absolute: false),
                'Revisar',
            )];
        }

        usort($rows, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_slice(array_column($rows, 1), 0, $limit);
    }

    /**
     * The days with overtime that wait for a decision, of whoever's base center asks for it.
     *
     * @return Builder<OvertimeDay>
     */
    private static function overtimeWaiting(): Builder
    {
        return OvertimeRules::days()->where('status', OvertimeStatus::Pending->value);
    }
}
