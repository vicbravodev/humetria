<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Attendance\Models\AttendanceOfflineMark;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What Asistencia leaves in Pendientes for whoever manages it: the days with corrections to answer (one row a person and day) and the marks made without
 * a connection that nobody reviewed yet, the one that has waited longest first, with who and their work center. Never the
 * reason a person wrote, a position nor a device.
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

        $days = DB::query()->fromSub(CorrectionDays::waiting()->toBase(), 'days')->select('id');

        return DB::query()->fromSub($days->unionAll(OfflineMarkPages::pending()->toBase()->select('id')), 'pending')->count();
    }

    public function items(User $user, int $limit): array
    {
        if (! $this->appliesTo($user)) {
            return [];
        }

        $corrections = CorrectionDays::waiting()->orderBy('created_at')->orderBy('id')->limit($limit)->get();
        $marks = OfflineMarkPages::pending()->orderBy('received_at')->orderBy('id')->limit($limit)->get();
        $people = $this->roster->findMany(array_values(array_unique([...$corrections->map(fn (CorrectionRequest $request): string => $request->employee_id)->all(), ...$marks->map(fn (AttendanceOfflineMark $mark): string => $mark->employee_id)->all()])));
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
            ...$corrections->map(fn (CorrectionRequest $request): array => $item(
                $request->employee_id,
                'Corrección del '.str_replace('.', '', CarbonImmutable::parse($request->dayDate())->isoFormat('D MMM')).' · '.trans_choice('{1} :count marca|[2,*] :count marcas', $request->marks),
                $request->created_at,
                ['status' => 'pending', 'request' => $request->id],
            ))->all(),
            ...$marks->map(fn (AttendanceOfflineMark $mark): array => $item($mark->employee_id, 'Marca sin conexión por revisar', $mark->received_at, ['status' => 'offline', 'request' => $mark->mark_id]))->all(),
        ];
        usort($rows, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_slice(array_column($rows, 1), 0, $limit);
    }
}
