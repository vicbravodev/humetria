<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\WorkCenters;

/**
 * The requests that came by a link and wait for RH, one row each, the oldest first: the same ones the page of Solicitudes
 * de alta opens on (a request sent twice waits apart, in Repetidas). Of Empleados, which every company has, for whoever
 * manages the organization.
 */
final readonly class SignupRequestsPendingWork implements PendingWork
{
    public function __construct(private Companies $companies, private WorkCenters $workCenters) {}

    public function module(): string
    {
        return PendingWork::ORGANIZATION;
    }

    public function appliesTo(User $user): bool
    {
        return $user->can('manage-organization');
    }

    public function count(User $user): int
    {
        return SignupRequest::query()->awaitingReview()->count();
    }

    public function items(User $user, int $limit): array
    {
        $requests = SignupRequest::query()->awaitingReview()
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'name', 'work_center_id', 'created_at']);

        if ($requests->isEmpty()) {
            return [];
        }

        $centers = [];

        foreach ($this->workCenters->all() as $center) {
            $centers[$center->id] = $center->name;
        }

        $page = route('tenant.employees.signup-requests.index', ['tenant' => $this->companies->current()->slug], false);
        $zone = config()->string('app.display_timezone');

        return array_values($requests->map(fn (SignupRequest $request): PendingItem => new PendingItem(
            'signups',
            'Solicitud de alta',
            $request->name,
            $centers[$request->work_center_id] ?? null,
            $request->created_at->setTimezone($zone)->toDateString(),
            null,
            $page,
            'Revisar',
        ))->all());
    }
}
