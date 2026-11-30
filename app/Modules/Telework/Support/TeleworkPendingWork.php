<?php

declare(strict_types=1);

namespace App\Modules\Telework\Support;

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Telework\Contracts\TeleworkRoute;
use App\Modules\Telework\Data\UnreviewedAccidents;
use App\Modules\Telework\Enums\NoticeKind;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Telework\Models\Teleworker;
use App\Modules\Telework\Models\WorkerNotice;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\WorkCenters;

/**
 * The accident notices (6.9) nobody reviewed, for Pendientes: one row per work center, as the panel tells them, naming the
 * person only when the notice is the center's only one. For whoever reviews them (the page it opens asks for
 * review-workplaces): RH every center, the Comisión only the ones it sits on (NoticeAccess). Never what a notice says.
 */
final readonly class TeleworkPendingWork implements PendingWork
{
    public function __construct(private TeleworkRoute $route, private WorkCenters $workCenters, private Companies $companies) {}

    public function module(): string
    {
        return 'nom037';
    }

    public function appliesTo(User $user): bool
    {
        return $user->can('review-workplaces');
    }

    public function count(User $user): int
    {
        return Teleworker::query()
            ->whereIn('id', WorkerNotice::query()->where('kind', NoticeKind::WorkRisk)->whereNull('reviewed_at')->select('teleworker_id'))
            ->when(! $user->can('manage-telework'), fn ($query) => $query->whereIn('work_center_id', CommitteeAssignment::query()->where('user_id', $user->id)->select('work_center_id')))
            ->distinct()
            ->count('work_center_id');
    }

    public function items(User $user, int $limit): array
    {
        $seated = $user->can('manage-telework') ? null : CommitteeAssignment::query()->where('user_id', $user->id)->pluck('work_center_id')->all();
        $accidents = array_filter($this->route->accidents(), fn (UnreviewedAccidents $accidents): bool => $seated === null || in_array($accidents->workCenterId, $seated, true));

        if ($accidents === []) {
            return [];
        }

        $names = array_column($this->workCenters->all(), 'name', 'id');
        $slug = $this->companies->current()->slug;

        return array_map(fn (UnreviewedAccidents $accidents): PendingItem => new PendingItem(
            'telework',
            $accidents->count === 1 ? 'Accidente sin revisar' : "{$accidents->count} accidentes sin revisar",
            $accidents->personName,
            $names[$accidents->workCenterId] ?? null,
            $accidents->since,
            null,
            // A lone notice opens on its own page (board V3-Aviso); several, on the center's list.
            $accidents->noticeId === null
                ? route('tenant.telework.notices.index', ['tenant' => $slug, 'center' => $accidents->workCenterId], false)
                : route('tenant.telework.notices.show', ['tenant' => $slug, 'notice' => $accidents->noticeId], false),
            'Revisar',
        ), array_slice(array_values($accidents), 0, $limit));
    }
}
