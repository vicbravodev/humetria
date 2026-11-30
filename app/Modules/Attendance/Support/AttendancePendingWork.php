<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Models\AttendanceOfflineMark;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What Asistencia leaves in Pendientes for whoever manages it: the correction requests to answer and the marks made without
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

        return DB::query()->fromSub(self::corrections()->toBase()->select('id')->unionAll(OfflineMarkPages::pending()->toBase()->select('id')), 'pending')->count();
    }

    public function items(User $user, int $limit): array
    {
        if (! $this->appliesTo($user)) {
            return [];
        }

        $corrections = self::corrections()->orderBy('created_at')->orderBy('id')->limit($limit)->get();
        $marks = OfflineMarkPages::pending()->orderBy('received_at')->orderBy('id')->limit($limit)->get();
        $people = $this->roster->findMany(array_values(array_unique([...$corrections->map(fn (CorrectionRequest $request): string => $request->employee_id)->all(), ...$marks->map(fn (AttendanceOfflineMark $mark): string => $mark->employee_id)->all()])));
        $centers = array_column(array_map(fn (WorkCenterSummary $center): array => ['id' => $center->id, 'name' => $center->name], $this->centers->all()), 'name', 'id');
        $zones = $this->zones->forCenters(array_values(array_unique(array_map(fn ($person): string => $person->workCenterId, $people))));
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
                // The day of the mark on the person's clock, in their center's zone (as the queue shows it).
                'Corrección de marca del '.str_replace('.', '', $request->proposed_at->setTimezone($zones[($people[$request->employee_id] ?? null)->workCenterId ?? ''] ?? $company)->isoFormat('D MMM')),
                $request->created_at,
                ['status' => 'pending', 'request' => $request->id],
            ))->all(),
            ...$marks->map(fn (AttendanceOfflineMark $mark): array => $item($mark->employee_id, 'Marca sin conexión por revisar', $mark->received_at, ['status' => 'offline', 'request' => $mark->mark_id]))->all(),
        ];
        usort($rows, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_slice(array_column($rows, 1), 0, $limit);
    }

    /** @return Builder<CorrectionRequest> */
    private static function corrections(): Builder
    {
        return CorrectionRequest::query()->where('status', CorrectionStatus::Pending);
    }
}
