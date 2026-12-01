<?php

declare(strict_types=1);

namespace App\Modules\Complaints\Support;

use App\Modules\Complaints\Models\ComplaintAssignment;

/** Ends a person's current assignments with the reason: they stay on record, and the cases they held may be held by nobody. */
final readonly class EndedAssignments
{
    /**
     * @return int how many assignments ended.
     */
    public function of(string $tenantId, int $userId, string $reason): int
    {
        return $this->ofMany($tenantId, [$userId], $reason);
    }

    /**
     * The same for several people at once, in one query.
     *
     * @param  list<int>  $userIds
     * @return int how many assignments ended.
     */
    public function ofMany(string $tenantId, array $userIds, string $reason): int
    {
        return ComplaintAssignment::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('user_id', $userIds)
            ->whereNull('ended_on')
            ->update(['ended_on' => Dates::today()->toDateString(), 'end_reason' => $reason]);
    }
}
