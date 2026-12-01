<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Campaigns\Contracts\CampaignRecords;
use App\Modules\Campaigns\Data\CampaignRecord;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;

/**
 * The people whose Guía I asks for a clinical assessment and are not channeled yet (num. 5.5), for Pendientes: one row per
 * evaluation, the same ones the panel tells, counted and never named. Only for whoever may see the Guía I.
 */
final readonly class ScreeningsPendingWork implements PendingWork
{
    public function __construct(
        private CampaignRecords $campaigns,
        private Nom035Route $nom035,
        private WorkCenters $workCenters,
        private Companies $companies,
    ) {}

    public function module(): string
    {
        return 'nom035';
    }

    public function appliesTo(User $user): bool
    {
        return $user->can('view-trauma-screenings');
    }

    // ponytail: several queries across Campaigns, Responses and Results (no joins between modules); one table of what waits if it weighs.
    public function count(User $user): int
    {
        return count($this->waiting($this->workCenters->all()));
    }

    public function items(User $user, int $limit): array
    {
        $centers = $this->workCenters->all();
        $waiting = array_slice($this->waiting($centers), 0, $limit);

        if ($waiting === []) {
            return [];
        }

        $names = array_column($centers, 'name', 'id');
        $slug = $this->companies->current()->slug;

        return array_map(fn (array $evaluation): PendingItem => new PendingItem(
            'screenings',
            $evaluation['people'] === 1 ? '1 persona espera valoración clínica' : "{$evaluation['people']} personas esperan valoración clínica",
            null,
            $names[$evaluation['campaign']->workCenterId] ?? null,
            $evaluation['since'],
            null,
            route('tenant.campaigns.screenings', ['tenant' => $slug, 'campaign' => $evaluation['campaign']->id], false),
            'Canalizar',
        ), $waiting);
    }

    /**
     * The evaluations with people left to channel, the oldest launched first.
     *
     * @param  list<WorkCenterSummary>  $centers
     * @return list<array{campaign: CampaignRecord, people: int, since: string}>
     */
    private function waiting(array $centers): array
    {
        $active = array_values(array_map(fn (WorkCenterSummary $center): string => $center->id, array_filter($centers, fn (WorkCenterSummary $center): bool => ! $center->archived)));
        $channelable = Nom035Route::channelable($active === [] ? [] : $this->campaigns->latestClosedEvaluations($active), $this->campaigns->current());

        if ($channelable === []) {
            return [];
        }

        $toChannel = $this->nom035->toChannel(array_map(fn (CampaignRecord $campaign): string => $campaign->id, $channelable));
        $waiting = [];

        foreach ($channelable as $campaign) {
            if (isset($toChannel[$campaign->id]) && $campaign->launchedDate !== null) {
                $waiting[] = ['campaign' => $campaign, 'people' => $toChannel[$campaign->id], 'since' => $campaign->launchedDate];
            }
        }

        usort($waiting, fn (array $a, array $b): int => $a['since'] <=> $b['since']);

        return $waiting;
    }
}
