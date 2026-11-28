<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\SystemSource;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Models\StageTransition;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The hiring metrics (design §6.8, research §3.6, ISO/TS 30430), in three queries, all from the history of the stages: it
 * keeps the vacancy, the stage types, the source and the date of each step when the retention deletes the candidate, so
 * deleting one changes no number. Each row counts in the period of the moment it happened, in its vacancy's center and area.
 *
 * - Time to fill: the median days from the requisition approved, or else the vacancy opened by RH, to the offer accepted.
 * - Time to hire: the median days from the application to the offer accepted. It pairs the two steps by their application,
 *   which the retention keeps for whoever was hired; an acceptance whose candidate it deleted later no longer counts.
 * - Stage conversion: the steps that reached each stage type or went past it (a step straight to the interview reached the
 *   screening too); a step back, or one that keeps the stage (rejecting, restoring, withdrawing, accepting), reaches none.
 * - Hires by source, offers accepted of those sent, and hires from inside the company (the source «Candidato interno»).
 */
final readonly class Metrics
{
    private const array RANKS = [StageType::Applied, StageType::Screening, StageType::Interview, StageType::Assessment, StageType::Offer, StageType::Hired];

    /** Each stage type reached, by its place in the process (as RANKS). */
    private const array REACHED = [1 => 'reached_applied', 2 => 'reached_screening', 3 => 'reached_interview', 4 => 'reached_assessment', 5 => 'reached_offer', 6 => 'reached_hired'];

    /** The place of the stage type a step came from and went to, from 1 (applied) to 6 (hired); 0 before applying. */
    private const string FROM_RANK = "(case stage_transitions.from_type when 'applied' then 1 when 'screening' then 2 when 'interview' then 3 when 'assessment' then 4 when 'offer' then 5 when 'hired' then 6 else 0 end)";

    private const string TO_RANK = "(case stage_transitions.to_type when 'applied' then 1 when 'screening' then 2 when 'interview' then 3 when 'assessment' then 4 when 'offer' then 5 when 'hired' then 6 else 0 end)";

    public function for(MetricsFilter $filter): MetricsData
    {
        $counts = $this->counts($filter);
        $medians = $this->medians($filter);
        $overall = $medians->first(fn (object $row): bool => self::number($row, 'overall') === 1.0);
        $sent = (int) self::number($counts, 'offers');
        $accepted = (int) self::number($counts, 'accepted');
        $hires = (int) self::number($counts, 'hired_count');
        $internal = (int) self::number($counts, 'internal');
        $conversion = [];
        $byMonth = [];

        foreach (self::RANKS as $type) {
            $conversion[$type->value] = (int) self::number($counts, "reached_{$type->value}");
        }

        foreach ($medians as $row) {
            if (self::number($row, 'overall') === 0.0 && is_string($row->month ?? null)) {
                $byMonth[$row->month] = self::days($row, 'fill') ?? 0.0;
            }
        }

        return new MetricsData(
            timeToFillDays: $overall === null ? null : self::days($overall, 'fill'),
            timeToHireDays: $overall === null ? null : self::days($overall, 'hire'),
            stageConversion: $conversion,
            hiresBySource: $this->hiresBySource($filter),
            offersSent: $sent,
            offersAccepted: $accepted,
            offerAcceptanceRate: $sent === 0 ? null : round($accepted / $sent * 100, 1),
            hires: $hires,
            internalHires: $internal,
            internalFillRate: $hires === 0 ? null : round($internal / $hires * 100, 1),
            timeToFillByMonth: $byMonth,
        );
    }

    private function counts(MetricsFilter $filter): object
    {
        $query = $this->steps($filter);

        // ponytail: a step back and then forward again counts twice; per-application firsts need application_id, which the
        // retention empties.
        foreach (self::REACHED as $rank => $alias) {
            $query->selectRaw('count(*) filter (where '.self::FROM_RANK.' < ? and '.self::TO_RANK.' >= ?) as '.$alias, [$rank, $rank]);
        }

        return $query
            ->selectRaw('count(*) filter (where stage_transitions.event = ?) as offers', [TransitionEvent::Offer->value])
            ->selectRaw('count(*) filter (where stage_transitions.event = ?) as accepted', [TransitionEvent::Accepted->value])
            ->selectRaw('count(*) filter (where stage_transitions.event = ?) as hired_count', [TransitionEvent::Hired->value])
            ->selectRaw('count(*) filter (where stage_transitions.event = ? and stage_transitions.source_id = (select sources.id from sources where sources.tenant_id = stage_transitions.tenant_id and sources.system_key = ?)) as internal', [TransitionEvent::Hired->value, SystemSource::InternalCandidate->value])
            ->first() ?? (object) [];
    }

    /** @return Collection<int, stdClass> the medians of each month, and of the whole period (overall = 1) */
    private function medians(MetricsFilter $filter): Collection
    {
        $accepted = $this->steps($filter)
            ->leftJoin('requisitions', 'requisitions.id', '=', 'vacancies.requisition_id')
            ->leftJoin('stage_transitions as applied', fn (JoinClause $join) => $join->on('applied.application_id', '=', 'stage_transitions.application_id')->where('applied.event', TransitionEvent::Applied->value))
            ->where('stage_transitions.event', TransitionEvent::Accepted->value)
            ->selectRaw("to_char(stage_transitions.occurred_at at time zone ?, 'YYYY-MM') as month", [config()->string('app.display_timezone')])
            ->selectRaw("extract(epoch from stage_transitions.occurred_at - case when requisitions.status = 'approved' then requisitions.decided_at else vacancies.published_at end) / 86400 as fill_days")
            ->selectRaw('extract(epoch from stage_transitions.occurred_at - applied.occurred_at) / 86400 as hire_days');

        return DB::query()->fromSub($accepted, 'accepted')
            ->selectRaw('month, grouping(month) as overall, percentile_cont(0.5) within group (order by fill_days) as fill, percentile_cont(0.5) within group (order by hire_days) as hire')
            ->groupByRaw('grouping sets ((month), ())')
            ->orderBy('month')
            ->get();
    }

    /** @return list<array{name: string, hires: int}> */
    private function hiresBySource(MetricsFilter $filter): array
    {
        return array_values($this->steps($filter)
            ->join('sources', 'sources.id', '=', 'stage_transitions.source_id')
            ->where('stage_transitions.event', TransitionEvent::Hired->value)
            ->groupBy('sources.id', 'sources.name')
            ->selectRaw('sources.name, count(*) as hires')
            ->orderByDesc('hires')->orderBy('sources.name')
            ->get()
            ->map(fn (object $row): array => ['name' => is_string($row->name ?? null) ? $row->name : '', 'hires' => (int) self::number($row, 'hires')])
            ->all());
    }

    /** The steps of the company in the period, of the vacancies of the center and the area. */
    private function steps(MetricsFilter $filter): Builder
    {
        return StageTransition::query()->toBase()
            ->join('vacancies', 'vacancies.id', '=', 'stage_transitions.vacancy_id')
            ->whereBetween('stage_transitions.occurred_at', [$filter->from, $filter->to])
            ->when($filter->workCenterId !== null, fn (Builder $query) => $query->where('vacancies.work_center_id', $filter->workCenterId))
            ->when($filter->area !== null, fn (Builder $query) => $query->where('vacancies.area', $filter->area));
    }

    private static function number(object $row, string $key): float
    {
        $value = $row->{$key} ?? null;

        return is_numeric($value) ? (float) $value : 0.0;
    }

    private static function days(object $row, string $key): ?float
    {
        $value = $row->{$key} ?? null;

        return is_numeric($value) ? round((float) $value, 1) : null;
    }
}
