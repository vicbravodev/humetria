<?php

declare(strict_types=1);

namespace App\Modules\Telework\Support;

use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * The work centers of the company the signed-in user may see in NOM-037: owner, hr and viewer see every one in use; the
 * committee only those it sits on. Reusable by any NOM-037 page that filters or chooses a center.
 */
final readonly class VisibleCenters
{
    public const int LIMIT = 20;

    public function __construct(private CommitteeGate $gate, private WorkCenters $workCenters) {}

    /**
     * The only center ids the user may see, or null when every center of the company is visible.
     *
     * @return list<string>|null
     */
    public function limitedTo(int $userId): ?array
    {
        return Gate::allows('manage-telework') || ! Gate::allows('review-workplaces') ? null : $this->gate->workCenterIds($userId);
    }

    /** Whether the center is in use and the user may see it in NOM-037, as its pages answer (an acta of it to print, too). */
    public function sees(int $userId, string $workCenterId): bool
    {
        $limit = $this->limitedTo($userId);

        return $this->workCenters->findActive($workCenterId) !== null && ($limit === null || in_array($workCenterId, $limit, true));
    }

    /**
     * The centers in use the user may see, by name, a page at a time.
     *
     * @return LengthAwarePaginator<int, WorkCenterSummary>
     */
    public function page(int $userId, int $perPage): LengthAwarePaginator
    {
        $limit = $this->limitedTo($userId);
        // array_slice() below numbers what it takes anew, here and in search().
        $visible = array_values(array_filter( // @pest-mutate-ignore: UnwrapArrayValues
            $this->workCenters->all(), fn (WorkCenterSummary $center): bool => ! $center->archived && ($limit === null || in_array($center->id, $limit, true))));
        $page = LengthAwarePaginator::resolveCurrentPage();

        return (new LengthAwarePaginator(array_slice($visible, ($page - 1) * $perPage, $perPage), count($visible), $perPage, $page, ['path' => LengthAwarePaginator::resolveCurrentPath()]))->withQueryString();
    }

    /**
     * Centers in use whose name has what was typed (accents and case ignored), by name.
     *
     * @return list<WorkCenterSummary>
     */
    public function search(int $userId, string $query): array
    {
        $limit = $this->limitedTo($userId);
        $needle = Str::lower(Str::ascii(trim($query)));

        return array_slice(array_values(array_filter($this->workCenters->all(), fn (WorkCenterSummary $center): bool => ! $center->archived // @pest-mutate-ignore: UnwrapArrayValues
            && ($limit === null || in_array($center->id, $limit, true))
            && str_contains(Str::lower(Str::ascii($center->name)), $needle))), 0, self::LIMIT);
    }
}
