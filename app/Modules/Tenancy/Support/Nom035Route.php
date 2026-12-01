<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Campaigns\Contracts\CampaignRecords;
use App\Modules\Campaigns\Data\CampaignRecord;
use App\Modules\Disclosure\Contracts\DisclosureStanding;
use App\Modules\Instruments\Contracts\Nom035Guides;
use App\Modules\Interventions\Contracts\ProgramStandings;
use App\Modules\Organization\Contracts\Headcount;
use App\Modules\Results\Contracts\EvaluationResults;
use App\Modules\Tenancy\Data\RouteProgress;

/**
 * The NOM-035 route of the company's work centers, put together from the modules that keep each part of it (Campaigns,
 * Disclosure, Responses, Results and Interventions) through their contracts, in a fixed number of queries whatever the number
 * of centers or evaluations. The people who require a clinical assessment are only ever counted.
 */
final readonly class Nom035Route
{
    public function __construct(
        private CampaignRecords $campaigns,
        private DisclosureStanding $disclosure,
        private EvaluationResults $results,
        private ProgramStandings $programs,
        private Headcount $headcount,
        private Nom035Guides $guides,
    ) {}

    /**
     * @param  list<string>  $workCenterIds
     * @param  list<CampaignRecord>  $current  what is on the go (CampaignRecords::current())
     * @param  array<string, CampaignRecord>  $latest  the latest closed evaluation of each center
     * @param  array<string, int>  $toChannel  people left to channel by campaign (`toChannel()`); empty for whoever may not see the Guía I
     * @param  list<CampaignRecord>  $screened  the campaigns of those centers that applied the Guía I (CampaignRecords::withGuideOne())
     * @return array<string, RouteProgress> by work center id
     */
    public function progress(array $workCenterIds, array $current, array $latest, array $toChannel, array $screened): array
    {
        return array_map(Nom035Stages::from(...), $this->facts($workCenterIds, $current, $latest, $toChannel, $screened));
    }

    /**
     * What the route of each center is read from (the same arguments as `progress()`).
     *
     * @param  list<string>  $workCenterIds
     * @param  list<CampaignRecord>  $current
     * @param  array<string, CampaignRecord>  $latest
     * @param  array<string, int>  $toChannel
     * @param  list<CampaignRecord>  $screened
     * @return array<string, Nom035Facts> by work center id
     */
    public function facts(array $workCenterIds, array $current, array $latest, array $toChannel, array $screened): array
    {
        $waiting = [];

        // Who waits is counted in every campaign of the center that applied the Guía I, not only its latest evaluation (N35-2).
        foreach ($screened as $campaign) {
            $waiting[$campaign->workCenterId] = ($waiting[$campaign->workCenterId] ?? 0) + ($toChannel[$campaign->id] ?? 0);
        }

        $latestIds = array_values(array_map(fn (CampaignRecord $campaign): string => $campaign->id, $latest));
        $policyInfo = $this->disclosure->policySummaries($workCenterIds);
        $policies = array_keys($policyInfo);
        $publishedOn = $this->disclosure->publishedOn($latestIds);
        $cycles = $this->campaigns->cycles($workCenterIds);
        $sharing = $this->disclosure->sharing($latestIds);
        $programs = $this->programs->forEvaluations($latestIds);
        $unreported = $this->results->withoutReportDetails($latestIds);
        $people = $this->headcount->byWorkCenter();
        $facts = [];

        foreach ($workCenterIds as $id) {
            $evaluations = array_filter($current, fn (CampaignRecord $campaign): bool => $campaign->workCenterId === $id && $campaign->kind === 'nom035_evaluation');
            $running = array_find($evaluations, fn (CampaignRecord $campaign): bool => $campaign->daysLeft !== null);
            $evaluated = $latest[$id] ?? null;
            $facts[$id] = new Nom035Facts(
                in_array($id, $policies, true),
                $cycles[$id]->standing,
                $cycles[$id]->until,
                $running === null ? null : [...self::answered($running), 'daysLeft' => $running->daysLeft ?? 0],
                array_any($evaluations, fn (CampaignRecord $campaign): bool => $campaign->launchedOn === null),
                array_intersect(['II', 'III'], $this->guides->for($people[$id] ?? 0, $id)) === [],
                $waiting[$id] ?? 0,
                $evaluated !== null && in_array($evaluated->id, $sharing['shared'], true),
                $evaluated === null ? null : $programs[$evaluated->id] ?? null,
                $evaluated !== null && ! in_array($evaluated->id, $unreported, true),
                $evaluated === null ? null : ['closedOn' => $evaluated->closedOn, ...self::answered($evaluated)],
                $evaluated !== null && in_array($evaluated->id, $sharing['unseen'], true),
                $evaluated === null || ! isset($evaluated->invited['nom035.guide-i']) ? null : ['answered' => $evaluated->answered['nom035.guide-i'] ?? 0, 'target' => $evaluated->invited['nom035.guide-i']],
                $policyInfo[$id] ?? null,
                $evaluated === null ? null : $publishedOn[$evaluated->id] ?? null,
                // Only an evaluation still in force can fall short; an overdue one is to be repeated anyway.
                $evaluated === null || $cycles[$id]->standing !== 'up_to_date' ? null : $this->guides->outgrown($evaluated->instruments, $people[$id] ?? 0, $id),
            );
        }

        return $facts;
    }

    /**
     * The campaigns whose Guía I may still have people to channel: every one that applied it, of any age (N35-2), and any
     * campaign launched, a Guía I by event included; each once.
     *
     * @param  list<CampaignRecord>  $screened  the campaigns that applied the Guía I (CampaignRecords::withGuideOne())
     * @param  list<CampaignRecord>  $current  what is on the go (CampaignRecords::current())
     * @return list<CampaignRecord>
     */
    public static function channelable(array $screened, array $current): array
    {
        $channelable = [];

        foreach ([...$screened, ...$current] as $campaign) {
            if ($campaign->launchedOn !== null) {
                $channelable[$campaign->id] ??= $campaign;
            }
        }

        return array_values($channelable);
    }

    /**
     * How many people of each campaign wait to be channeled (num. 5.5): still in the company and without a record.
     *
     * @param  list<string>  $campaignIds
     * @return array<string, int> by campaign id; one with nobody left is left out
     */
    public function toChannel(array $campaignIds): array
    {
        return $this->results->waitingCounts($campaignIds);
    }

    /**
     * Who answered the guide that measures the evaluation (the last one applied), against its sample when a Guía III takes
     * one and against everyone invited to it when not.
     *
     * @return array{answered: int, target: int}
     */
    public static function answered(CampaignRecord $campaign): array
    {
        $main = array_last($campaign->instruments) ?? '';
        $sampleSize = $main === 'nom035.guide-iii' ? $campaign->sampleSize : null;

        return ['answered' => $campaign->answered[$main] ?? 0, 'target' => $sampleSize ?? $campaign->invited[$main] ?? 0];
    }
}
