<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Models\StageTransition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The hiring metrics (design §6.8, research §3.6, ISO/TS 30430), in four queries, all from the history of the stages. Each
 * step keeps its vacancy, stage types, source and date, and a copy of its application's id, day of application and whether
 * it was internal, when the retention deletes the candidate: deleting one changes no number. The center and the area are
 * those of the vacancy today. No rate can pass 100 %.
 *
 * - Time to fill: the median days from the requisition approved, or else the vacancy opened by RH, to each offer accepted in
 *   the period.
 * - Time to hire: the median days from the application to each offer accepted in the period.
 * - Stage conversion, by cohort: of the applications of the period (by their day of application), how many reached each
 *   stage type or went past it, at any time. Each application counts once however it moved back and forth.
 * - Offer acceptance: of the offers answered in the period, the accepted ones.
 * - Hires by source, and hires of someone of the company (an employee when the step was written, whatever their source).
 *
 * The step a closing vacancy writes (`closed`) keeps the stage and is none of the counted events: no number changes by it.
 */
final readonly class Metrics
{
    private const array RANKS = [StageType::Applied, StageType::Screening, StageType::Interview, StageType::Assessment, StageType::Offer, StageType::Hired]; // @pest-mutate-ignore: RemoveArrayItem

    /** Each stage type reached, by its place in the process (as RANKS). */
    private const array REACHED = [1 => 'reached_applied', 2 => 'reached_screening', 3 => 'reached_interview', 4 => 'reached_assessment', 5 => 'reached_offer', 6 => 'reached_hired']; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** The place of the stage type a step went to, from 1 (applied) to 6 (hired). */
    private const string TO_RANK = "(case stage_transitions.to_type when 'applied' then 1 when 'screening' then 2 when 'interview' then 3 when 'assessment' then 4 when 'offer' then 5 when 'hired' then 6 else 0 end)";

    public function for(MetricsFilter $filter): MetricsData
    {
        $counts = $this->counts($filter);
        $reached = $this->conversion($filter);
        $medians = $this->medians($filter);
        $overall = $medians->first(fn (object $row): bool => self::number($row, 'overall') === 1.0);
        $accepted = (int) self::number($counts, 'accepted');
        $answered = $accepted + (int) self::number($counts, 'declined');
        $hires = (int) self::number($counts, 'hired_count');
        $internal = (int) self::number($counts, 'internal');
        $conversion = [];
        $byMonth = [];

        foreach (self::RANKS as $index => $type) {
            $conversion[$type->value] = (int) self::number($reached, self::REACHED[$index + 1]);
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
            offersAnswered: $answered,
            offersAccepted: $accepted,
            offerAcceptanceRate: $answered === 0 ? null : round($accepted / $answered * 100, 1),
            hires: $hires,
            internalHires: $internal,
            internalFillRate: $hires === 0 ? null : round($internal / $hires * 100, 1),
            timeToFillByMonth: $byMonth,
        );
    }

    /** The median days to fill of the offers accepted in the period, in one query (Humi tells it). */
    public function timeToFill(MetricsFilter $filter): ?float
    {
        $overall = $this->medians($filter)->first(fn (object $row): bool => self::number($row, 'overall') === 1.0);

        return $overall === null ? null : self::days($overall, 'fill');
    }

    private function counts(MetricsFilter $filter): object
    {
        return $this->steps($filter)
            ->selectRaw('count(*) filter (where stage_transitions.event = ?) as accepted', [TransitionEvent::Accepted->value])
            ->selectRaw('count(*) filter (where stage_transitions.event = ?) as declined', [TransitionEvent::Declined->value])
            ->selectRaw('count(*) filter (where stage_transitions.event = ?) as hired_count', [TransitionEvent::Hired->value])
            ->selectRaw('count(*) filter (where stage_transitions.event = ? and stage_transitions.internal) as internal', [TransitionEvent::Hired->value])
            ->first() ?? (object) [];
    }

    /** Of the applications of the period, how many reached each stage or went past it: the furthest each one got. */
    private function conversion(MetricsFilter $filter): object
    {
        $furthest = $this->steps($filter, 'stage_transitions.applied_at')
            ->groupBy('stage_transitions.application_ref')
            ->selectRaw('max('.self::TO_RANK.') as furthest');
        $query = DB::query()->fromSub($furthest, 'applications');

        foreach (self::REACHED as $rank => $alias) {
            $query->selectRaw('count(*) filter (where furthest >= ?) as '.$alias, [$rank]);
        }

        return $query->first() ?? (object) [];
    }

    /** @return Collection<int, stdClass> the medians of each month, and of the whole period (overall = 1) */
    private function medians(MetricsFilter $filter): Collection
    {
        $accepted = $this->steps($filter)
            ->leftJoin('requisitions', 'requisitions.id', '=', 'vacancies.requisition_id')
            ->where('stage_transitions.event', TransitionEvent::Accepted->value)
            ->selectRaw("to_char(stage_transitions.occurred_at at time zone ?, 'YYYY-MM') as month", [config()->string('app.display_timezone')])
            ->selectRaw("extract(epoch from stage_transitions.occurred_at - case when requisitions.status = 'approved' then requisitions.decided_at else vacancies.published_at end) / 86400 as fill_days")
            ->selectRaw('extract(epoch from stage_transitions.occurred_at - stage_transitions.applied_at) / 86400 as hire_days');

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

    /** The steps of the company of the vacancies of the center and the area, whose moment (or day of application) is in the period. */
    private function steps(MetricsFilter $filter, string $when = 'stage_transitions.occurred_at'): Builder
    {
        return StageTransition::query()->toBase()
            ->join('vacancies', 'vacancies.id', '=', 'stage_transitions.vacancy_id')
            ->whereBetween($when, [$filter->from, $filter->to])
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
