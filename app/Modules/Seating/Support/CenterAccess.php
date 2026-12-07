<?php

declare(strict_types=1);

namespace App\Modules\Seating\Support;

use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Illuminate\Http\Request;

/**
 * The work center a request asks for, if the signed-in user may see it: a center of another company, an archived one, a
 * made-up one and (for the Comisión) one it does not sit on are all a 404.
 */
final readonly class CenterAccess
{
    public function __construct(private WorkCenters $workCenters, private VisibleCenters $visible) {}

    public function userId(Request $request): int
    {
        $user = $request->user();
        abort_if($user === null, 403);

        return $user->id;
    }

    public function find(Request $request, string $workCenterId): WorkCenterSummary
    {
        return $this->visibleTo($this->userId($request), $workCenterId) ?? abort(404);
    }

    /** The center, while it is in use and `$userId` may see it in Ley Silla (an acta of it to print, too); null otherwise. */
    public function visibleTo(int $userId, string $workCenterId): ?WorkCenterSummary
    {
        $center = $this->workCenters->findActive($workCenterId);
        $limit = $this->visible->limitedTo($userId);

        return $center !== null && ($limit === null || in_array($center->id, $limit, true)) ? $center : null;
    }
}
