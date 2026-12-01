<?php

declare(strict_types=1);

namespace App\Modules\Leave\Support;

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Leave\Enums\RequestStatus;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveStartDateReview;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What Vacaciones leaves in Pendientes: the requests that reached RH (the tab «Por atender»), the one that starts soonest
 * first, with who asked and their work center; then each corrected start date to confirm, on the person's record. Never the note, the type nor the reason of a rejection.
 */
final readonly class VacationsPendingWork implements PendingWork
{
    public function __construct(private Roster $roster, private WorkCenters $centers, private Companies $companies) {}

    public function module(): string
    {
        return 'vacations';
    }

    public function appliesTo(User $user): bool
    {
        // Who may resolve it and open the page it links to (RoutePermissions), never a row that answers 403.
        return $user->can('view-vacations') && $user->can('manage-vacations');
    }

    public function count(User $user): int
    {
        if (! $this->appliesTo($user)) {
            return 0;
        }

        // One query: the requests, with the reviews counted beside them.
        $counts = self::waiting()->toBase()->selectRaw('count(*)::int as requests')->selectSub(self::reviews()->toBase()->selectRaw('count(*)::int'), 'reviews')->first();

        return (is_int($counts?->requests) ? $counts->requests : 0) + (is_int($counts?->reviews) ? $counts->reviews : 0);
    }

    public function items(User $user, int $limit): array
    {
        if (! $this->appliesTo($user)) {
            return [];
        }

        $requests = self::waiting()->orderBy('starts_on')->orderBy('escalated_at')->orderBy('id')->limit($limit)->get();
        $room = $limit - $requests->count();
        $reviews = $room > 0 ? self::reviews()->orderBy('raised_at')->orderBy('id')->limit($room)->get() : new Collection;
        $people = $this->roster->findMany(array_values(array_unique([
            ...$requests->map(fn (LeaveRequest $request): string => $request->employee_id)->all(),
            ...$reviews->map(fn (LeaveStartDateReview $review): string => $review->employee_id)->all(),
        ])));
        $centers = array_column(array_map(fn (WorkCenterSummary $center): array => ['id' => $center->id, 'name' => $center->name], $this->centers->all()), 'name', 'id');
        $slug = $this->companies->current()->slug;
        $href = route('tenant.vacations.requests.index', ['tenant' => $slug, 'tab' => 'attend'], absolute: false);
        $zone = config()->string('app.display_timezone');

        $corrected = array_values($reviews->map(fn (LeaveStartDateReview $review): PendingItem => new PendingItem(
            'vacations',
            'Fecha de ingreso corregida: confirma sus periodos',
            ($people[$review->employee_id] ?? null)?->name,
            $centers[($people[$review->employee_id] ?? null)->workCenterId ?? ''] ?? null,
            $review->raised_at->setTimezone($zone)->toDateString(),
            null,
            route('tenant.vacations.employees.show', ['tenant' => $slug, 'employee' => $review->employee_id], absolute: false),
            'Revisar',
        ))->all());

        return [...array_values($requests->map(fn (LeaveRequest $request): PendingItem => new PendingItem(
            'vacations',
            self::title($request),
            ($people[$request->employee_id] ?? null)?->name,
            $centers[($people[$request->employee_id] ?? null)->workCenterId ?? ''] ?? null,
            ($request->escalated_at ?? $request->created_at)->setTimezone($zone)->toDateString(),
            $request->starts_on->toDateString(),
            $href,
            'Revisar',
        ))->all()), ...$corrected];
    }

    /**
     * The corrected start dates RH has not confirmed (criterio C-21).
     *
     * @return Builder<LeaveStartDateReview>
     */
    private static function reviews(): Builder
    {
        return LeaveStartDateReview::query()->whereNull('confirmed_at');
    }

    /** @return Builder<LeaveRequest> */
    private static function waiting(): Builder
    {
        return LeaveRequest::query()->where('status', RequestStatus::Requested)->whereNotNull('escalated_at');
    }

    /** «Solicitud de 5 días (del 15 dic al 19 dic)». */
    private static function title(LeaveRequest $request): string
    {
        $day = fn (CarbonImmutable $date): string => str_replace('.', '', $date->isoFormat('D MMM'));
        $days = $request->working_days === 1 ? '1 día' : "{$request->working_days} días";

        return "Solicitud de {$days} (del {$day($request->starts_on)} al {$day($request->ends_on)})";
    }
}
