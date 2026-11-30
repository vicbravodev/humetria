<?php

declare(strict_types=1);

namespace App\Modules\Results\Support;

use App\Modules\Campaigns\Data\CampaignRecord;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Responses\Contracts\ResponseReader;
use App\Modules\Results\Contracts\EvaluationResults;
use App\Modules\Results\Models\ReportDetails;
use App\Modules\Results\Models\ScreeningReferral;

final readonly class CompanyEvaluationResults implements EvaluationResults
{
    public function __construct(private ResponseReader $responses, private RiskDistribution $distribution, private Roster $roster) {}

    public function withoutReportDetails(array $campaignIds): array
    {
        if ($campaignIds === []) {
            return [];
        }

        $filled = ReportDetails::query()->whereIn('campaign_id', $campaignIds)->get(['campaign_id'])->map(fn (ReportDetails $details): string => $details->campaign_id)->all();

        return array_values(array_diff($campaignIds, $filled));
    }

    public function waitingCounts(array $campaignIds): array
    {
        $requiring = $this->responses->requiringIds($campaignIds);

        if ($requiring === []) {
            return [];
        }

        $channeled = [];

        foreach (ScreeningReferral::query()->whereIn('campaign_id', array_keys($requiring))->get(['campaign_id', 'employee_id']) as $referral) {
            $channeled[$referral->campaign_id][] = $referral->employee_id;
        }

        $active = array_flip($this->roster->activeAmong(array_values(array_unique(array_merge(...array_values($requiring))))));
        $counts = [];

        foreach ($campaignIds as $id) {
            $waiting = array_filter(array_diff($requiring[$id] ?? [], $channeled[$id] ?? []), fn (string $person): bool => isset($active[$person]));

            if ($waiting !== []) {
                $counts[$id] = count($waiting);
            }
        }

        return $counts;
    }

    public function finalLevels(CampaignRecord $campaign): ?array
    {
        $guide = ResultsPages::riskGuide($campaign);

        if ($guide === null || ! $campaign->closed) {
            return null;
        }

        $result = $this->distribution->at($campaign->minGroup)->of($guide, $this->responses->anonymous($campaign->id, $guide));

        return $result['visible'] ? $result['final'] : null;
    }
}
