<?php

declare(strict_types=1);

namespace App\Modules\Campaigns\Contracts;

use App\Modules\Campaigns\Data\CampaignRecord;
use App\Modules\Campaigns\Data\ComplianceCycle;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The campaigns of the current company as other modules read them: what was applied, to how many, when, and how many
 * people answered each guide. Never what they answered.
 */
interface CampaignRecords
{
    /** A campaign by id; null when it does not exist or belongs to another company. */
    public function find(string $id): ?CampaignRecord;

    /**
     * What is on the go: the campaigns in course, the soonest to close first; then the drafts and the campaigns closed
     * in the last 30 days, the newest first.
     *
     * @return list<CampaignRecord>
     */
    public function current(): array;

    /**
     * The closed NOM-035 evaluations (Guía I by event left out), the latest first, a page at a time.
     *
     * @return LengthAwarePaginator<int, CampaignRecord>
     */
    public function closedEvaluations(int $perPage, string $pageName = 'page'): LengthAwarePaginator;

    /**
     * The closed NOM-035 evaluations of one work center (Guía I by event left out), the latest first.
     *
     * @return list<CampaignRecord>
     */
    public function closedAt(string $workCenterId): array;

    /**
     * The latest closed NOM-035 evaluation (Guía I by event left out) of each of those work centers, in a fixed number of queries.
     *
     * @param  list<string>  $workCenterIds
     * @return array<string, CampaignRecord> by work center id; a center without a closed evaluation is left out.
     */
    public function latestClosedEvaluations(array $workCenterIds): array;

    /**
     * Every launched campaign of those work centers that applied the Guía I, of any kind (an evaluation or a Guía I by event)
     * and age, running or closed: who requires a clinical assessment may come from any of them (num. 5.5). The latest
     * launched first, in a fixed number of queries.
     *
     * @param  list<string>  $workCenterIds
     * @return list<CampaignRecord>
     */
    public function withGuideOne(array $workCenterIds): array;

    /**
     * Where each work center stands in its two-year cycle of NOM-035 evaluations (num. 7.9).
     *
     * @param  list<string>  $workCenterIds
     * @return array<string, ComplianceCycle> by work center id, in the order given
     */
    public function cycles(array $workCenterIds): array;

    /** Whether the current company has launched any campaign, of any kind: one in course or already closed. */
    public function anyLaunched(): bool;
}
