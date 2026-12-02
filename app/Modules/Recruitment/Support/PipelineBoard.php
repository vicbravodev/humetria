<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Enums\WorkMode;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\RejectionReason;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyOpening;
use App\Modules\Recruitment\Models\VacancyQuestion;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * The process of one vacancy as RH works it: a lane per stage with how many it holds and its first cards, the oldest first;
 * «Ver N más» brings five more of one lane. The views split the applications in process (the hired too), rejected and
 * withdrawn; a search by name and the filter of those who failed a knockout question narrow every lane. Each card carries
 * only what the board shows: the name (with the candidate it opens), the source, the next step, a bar, the knockout flag and its days in the stage; never
 * the CV, the answers nor the email. Whoever does not review candidates gets the counts alone. All of it in a fixed number of queries, however many applications there are.
 *
 * @phpstan-type Card array{id: string, candidateId: string, name: string, source: string, stageId: string, next: array{text: string, icon: string}, score: array{label: string, met: int, of: int}|null, knockout: bool, days: int, late: bool}
 */
final readonly class PipelineBoard
{
    public const int PER_LANE = 5; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Days in a stage after which a card is late: the same five as the reminder of a waiting requisition. */
    public const int LATE_AFTER_DAYS = 5; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** The views and the dispositions each shows; the first is the default. */
    private const array VIEWS = [
        'active' => [Disposition::Active, Disposition::Hired], // @pest-mutate-ignore: RemoveArrayItem
        // Those the close of the vacancy ended (I1) wait with the rejected: out of the process, never brought back.
        'rejected' => [Disposition::Rejected, Disposition::Closed], // @pest-mutate-ignore: RemoveArrayItem
        'withdrawn' => [Disposition::Withdrawn], // @pest-mutate-ignore: RemoveArrayItem
    ];

    private const array MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic']; // @pest-mutate-ignore: RemoveArrayItem

    public function __construct(private WorkCenters $workCenters) {}

    /**
     * @param  string  $stage  the stage in focus: its id, or a type for the first stage of it (the vacancies list links so)
     * @param  int  $page  how many pages of five the stage in focus shows
     * @return array<string, mixed>
     */
    public function show(Vacancy $vacancy, string $view, string $search, bool $knockout, string $stage, int $page, bool $canReview): array
    {
        // Whoever only sees recruitment sees how many, never who: no cards, and no search, so a typed name cannot tell from
        // the counts whether that person applied.
        $search = $canReview ? $search : '';
        $stages = PipelineStage::query()->where('vacancy_id', $vacancy->id)->orderBy('position')->get(['id', 'name', 'type']);
        $focus = $stages->firstWhere('id', $stage) ?? $stages->firstWhere('type', StageType::tryFrom($stage)) ?? $stages->first();
        $page = max(1, $page);
        $scope = fn (): Builder => Application::query()->where('vacancy_id', $vacancy->id)
            ->whereIn('candidate_id', Candidate::query()->select('id')->whereNull('blocked_at')->matching(['name'], $search));
        $totals = $this->totals($scope());
        // A closed vacancy with nobody left in its process opens on how its applications ended.
        $view = array_key_exists($view, self::VIEWS) ? $view : ($vacancy->status === VacancyStatus::Closed && $totals['active'] === 0 ? 'rejected' : 'active');
        $filtered = fn (): Builder => $scope()->whereIn('disposition', self::VIEWS[$view])->when($knockout, fn (Builder $query) => $query->whereNotNull('knockout_failed_at'));
        $counts = $filtered()->toBase()->groupBy('pipeline_stage_id')->selectRaw('pipeline_stage_id, count(*) as total')->pluck('total', 'pipeline_stage_id');
        $types = $stages->mapWithKeys(fn (PipelineStage $lane): array => [$lane->id => $lane->type])->all();
        $cards = $canReview ? $this->cards($filtered(), $types, [$focus?->id, self::PER_LANE * $page]) : [];
        $reasons = RejectionReason::query()->orderBy('position')->get(['id', 'name', 'archived_at']);

        return [
            'vacancy' => [...$this->vacancy($vacancy), 'closed' => $vacancy->status !== VacancyStatus::Closed || $vacancy->closed_at === null ? null : [
                'on' => $vacancy->closed_at->setTimezone(config()->string('app.display_timezone'))->toDateString(),
                'reason' => $vacancy->close_reason,
                'hired' => $totals['hired'],
            ]],
            'view' => $view,
            'counts' => ['active' => $totals['active'], 'rejected' => $totals['rejected'], 'withdrawn' => $totals['withdrawn']],
            'knockout' => [
                'count' => $totals['knockout'],
                'only' => $knockout,
                'questions' => VacancyQuestion::query()->where('vacancy_id', $vacancy->id)->where('knockout', true)->orderBy('position')->pluck('text')->all(),
            ],
            'filters' => ['q' => $search],
            'stage' => $focus?->id,
            'page' => $page,
            'lanes' => $stages->map(function (PipelineStage $lane) use ($counts, $cards, $canReview): array {
                $mine = $cards[$lane->id] ?? [];
                $count = self::number($counts[$lane->id] ?? 0);

                return ['id' => $lane->id, 'name' => $lane->name, 'type' => $lane->type->value, 'count' => $count, 'cards' => $mine, 'more' => $canReview ? $count - count($mine) : 0];
            })->all(),
            'reasons' => $canReview ? $reasons->whereNull('archived_at')->map(fn (RejectionReason $reason): array => ['value' => $reason->id, 'label' => $reason->name])->values()->all() : [],
            'sources' => $canReview ? Source::query()->whereNull('archived_at')->whereNull('system_key')->orderBy('position')->get(['id', 'name'])
                ->map(fn (Source $source): array => ['value' => $source->id, 'label' => $source->name])->all() : [],
        ];
    }

    /**
     * The applications of each view, and those still in process that failed a knockout question, in one query.
     *
     * @param  Builder<Application>  $query
     * @return array{active: int, rejected: int, withdrawn: int, knockout: int, hired: int}
     */
    private function totals(Builder $query): array
    {
        $row = $query->toBase()->selectRaw(
            "count(*) filter (where disposition in ('active', 'hired')) as active, count(*) filter (where disposition in ('rejected', 'closed')) as rejected, "
            ."count(*) filter (where disposition = 'withdrawn') as withdrawn, count(*) filter (where disposition = 'active' and knockout_failed_at is not null) as knockout, "
            ."count(*) filter (where disposition = 'hired') as hired",
        )->first();

        return [
            'active' => self::number($row->active ?? 0), 'rejected' => self::number($row->rejected ?? 0),
            'withdrawn' => self::number($row->withdrawn ?? 0), 'knockout' => self::number($row->knockout ?? 0), 'hired' => self::number($row->hired ?? 0),
        ];
    }

    /**
     * The first cards of each lane, the oldest application first; the lane in focus shows `$focusLimit` of them. One query
     * ranks them, and one more per kind of data fills all the cards at once.
     *
     * @param  Builder<Application>  $query
     * @param  array<string, StageType>  $types  of the stages, by id
     * @param  array{string|null, int}  $focus  the lane in focus and how many cards it shows
     * @return array<string, list<Card>> by stage
     */
    private function cards(Builder $query, array $types, array $focus): array
    {
        [$focusId, $focusLimit] = $focus;
        $ranked = $query->toBase()
            ->select(['id', 'candidate_id', 'pipeline_stage_id', 'source_id', 'disposition', 'rejection_reason_id', 'knockout_failed_at', 'applied_at'])
            ->selectRaw('row_number() over (partition by pipeline_stage_id order by applied_at, id) as rank');
        $rows = DB::query()->fromSub($ranked, 'ranked')
            ->where(fn (QueryBuilder $limit) => $limit->where('rank', '<=', self::PER_LANE)->orWhere(fn (QueryBuilder $lane) => $lane->where('pipeline_stage_id', $focusId)->where('rank', '<=', $focusLimit)))
            ->orderBy('rank')->get();
        $ids = array_values($rows->pluck('id')->all());
        $names = Candidate::query()->whereIn('id', $rows->pluck('candidate_id')->all())->pluck('name', 'id');
        $sources = Source::query()->whereIn('id', $rows->pluck('source_id')->all())->pluck('name', 'id');
        $entered = StageTransition::query()->toBase()->whereIn('application_id', $ids)->groupBy('application_id')->selectRaw('application_id, max(occurred_at) as entered')->pluck('entered', 'application_id');
        $ai = AiAssessment::query()->toBase()->whereIn('application_id', $ids)->orderBy('application_id')->orderByDesc('created_at')
            ->selectRaw('distinct on (application_id) application_id, met_count, criteria_count')->get()->keyBy('application_id');
        $interviews = $this->interviews($ids);
        // The offer of each card that still says something: the one in play, or the one accepted.
        $offers = Offer::query()->toBase()->whereIn('application_id', $ids)->whereIn('status', [OfferStatus::PendingApproval->value, OfferStatus::Approved->value, OfferStatus::Sent->value, OfferStatus::Accepted->value])
            ->get(['application_id', 'status', 'expires_at', 'start_on'])->keyBy('application_id');
        $reasons = RejectionReason::query()->whereIn('id', $rows->pluck('rejection_reason_id')->filter()->all())->pluck('name', 'id');
        $now = CarbonImmutable::now();
        $lanes = [];

        foreach ($rows as $row) {
            $id = self::text($row->id);
            $stageId = self::text($row->pipeline_stage_id);
            $disposition = Disposition::from(self::text($row->disposition));
            $type = $types[$stageId] ?? StageType::Applied;
            $days = (int) floor(CarbonImmutable::parse(self::text($entered[$id] ?? $row->applied_at))->diffInDays($now));
            $late = $disposition === Disposition::Active && $type !== StageType::Hired && $days >= self::LATE_AFTER_DAYS;
            $meeting = $interviews[$id] ?? null;
            $assessment = $ai[$id] ?? null;

            $lanes[$stageId][] = [
                'id' => $id,
                'candidateId' => self::text($row->candidate_id),
                'name' => self::text($names[self::text($row->candidate_id)] ?? ''),
                'source' => self::text($sources[self::text($row->source_id)] ?? ''),
                'stageId' => $stageId,
                'next' => $this->offerNext($disposition, $offers[$id] ?? null) ?? $this->next($disposition, $type, $late, $meeting, self::text($reasons[self::text($row->rejection_reason_id)] ?? '')),
                'score' => match (true) { // @pest-mutate-ignore: TrueToFalse
                    in_array($type, [StageType::Interview, StageType::Assessment], true) && $meeting !== null && $meeting['expected'] > 0 => ['label' => 'Evaluaciones', 'met' => $meeting['received'], 'of' => $meeting['expected']],
                    $assessment !== null && self::number($assessment->criteria_count) > 0 => ['label' => 'IA · requisitos', 'met' => self::number($assessment->met_count), 'of' => self::number($assessment->criteria_count)],
                    default => null,
                },
                'knockout' => $row->knockout_failed_at !== null,
                'days' => $days,
                'late' => $late,
            ];
        }

        return $lanes;
    }

    /**
     * The interviews of the cards: the next one still to come, the last one held, how many interviewers each was given and
     * how many scorecards came in. One query.
     *
     * @param  list<mixed>  $ids
     * @return array<string, array{next: CarbonImmutable|null, last: CarbonImmutable|null, expected: int, received: int}>
     */
    private function interviews(array $ids): array
    {
        $now = CarbonImmutable::now();
        $rows = Interview::query()->toBase()->whereIn('interviews.application_id', $ids)->whereNull('interviews.cancelled_at')
            ->leftJoin('interview_interviewers', 'interview_interviewers.interview_id', '=', 'interviews.id')
            ->leftJoin('scorecards', fn (JoinClause $join) => $join->on('scorecards.interview_id', '=', 'interviews.id')->whereNotNull('scorecards.submitted_at'))
            ->groupBy('interviews.application_id')
            ->selectRaw('interviews.application_id, min(interviews.starts_at) filter (where interviews.starts_at > ?) as next_at, max(interviews.ends_at) filter (where interviews.ends_at <= ?) as last_at, '
                .'count(distinct interview_interviewers.id) as expected, count(distinct scorecards.id) as received', [$now, $now])
            ->get();
        $interviews = [];

        foreach ($rows as $row) {
            $interviews[self::text($row->application_id)] = [
                'next' => $row->next_at === null ? null : CarbonImmutable::parse(self::text($row->next_at)),
                'last' => $row->last_at === null ? null : CarbonImmutable::parse(self::text($row->last_at)),
                'expected' => self::number($row->expected),
                'received' => self::number($row->received),
            ];
        }

        return $interviews;
    }

    /**
     * What a card in the process waits for when it has an offer: its approval, being sent, the candidate's answer, or its hire;
     * a hired one, the first day of the offer it accepted.
     *
     * @return array{text: string, icon: string}|null
     */
    private function offerNext(Disposition $disposition, ?object $offer): ?array
    {
        if ($disposition === Disposition::Hired && isset($offer->start_on) && self::text($offer->status ?? '') === OfferStatus::Accepted->value) {
            return ['text' => 'Ingresa el '.CarbonImmutable::parse(self::text($offer->start_on))->translatedFormat('j \\d\\e F'), 'icon' => 'hired'];
        }

        if ($disposition !== Disposition::Active || $offer === null) {
            return null;
        }

        $expires = isset($offer->expires_at) ? CarbonImmutable::parse(self::text($offer->expires_at)) : null;

        return match (self::text($offer->status ?? '')) {
            OfferStatus::PendingApproval->value => ['text' => 'Por aprobar', 'icon' => 'alert'],
            OfferStatus::Approved->value => ['text' => 'Oferta lista para enviar', 'icon' => 'mail'],
            OfferStatus::Sent->value => $expires !== null && $expires->isPast()
                ? ['text' => 'La oferta venció el '.OfferWording::short($expires), 'icon' => 'alert']
                : ['text' => 'Oferta enviada · vence el '.OfferWording::short($expires ?? CarbonImmutable::now()), 'icon' => 'mail'],
            OfferStatus::Accepted->value => ['text' => 'Aceptó la oferta', 'icon' => 'check'],
            default => null,
        };
    }

    /**
     * What the card waits for, from what exists: its interviews, else its stage (an offer speaks first: offerNext, and so does
     * a hire's first day).
     *
     * @param  array{next: CarbonImmutable|null, last: CarbonImmutable|null, expected: int, received: int}|null  $meeting
     * @return array{text: string, icon: string}
     */
    private function next(Disposition $disposition, StageType $type, bool $late, ?array $meeting, string $reason): array
    {
        return match (true) { // @pest-mutate-ignore: TrueToFalse
            $disposition === Disposition::Rejected => ['text' => $reason === '' ? 'Rechazada' : "Rechazada: {$reason}", 'icon' => 'rejected'],
            $disposition === Disposition::Withdrawn => ['text' => 'Se retiró del proceso', 'icon' => 'withdrawn'],
            $disposition === Disposition::Closed => ['text' => 'Vacante cerrada', 'icon' => 'rejected'],
            $disposition === Disposition::Hired || $type === StageType::Hired => ['text' => 'Contratado', 'icon' => 'hired'],
            $meeting !== null && $meeting['next'] !== null => ['text' => 'Entrevista el '.self::moment($meeting['next']), 'icon' => 'calendar'],
            $meeting !== null && $meeting['last'] !== null => ['text' => 'Entrevistado el '.self::moment($meeting['last']), 'icon' => 'check'],
            default => ['text' => match ($type) {
                StageType::Applied => 'Por revisar',
                StageType::Screening => 'Por filtrar',
                StageType::Interview => 'Entrevista por agendar',
                StageType::Assessment => 'Evaluación por capturar',
                StageType::Offer => 'Oferta en curso',
            }, 'icon' => $late ? 'alert' : match ($type) {
                StageType::Applied => 'review',
                StageType::Offer => 'mail',
                default => 'clock',
            }],
        };
    }

    /**
     * The header of the board: the title and state, the openings, where, the range and when it went out.
     *
     * @return array<string, mixed>
     */
    private function vacancy(Vacancy $vacancy): array
    {
        $seats = VacancyOpening::query()->toBase()->where('vacancy_id', $vacancy->id)->where('status', '!=', 'cancelled')
            ->selectRaw("count(*) as total, count(*) filter (where status = 'filled') as filled")->first();
        $center = $vacancy->work_center_id === null ? null : $this->workCenters->findActive($vacancy->work_center_id);

        return [
            'id' => $vacancy->id,
            'title' => $vacancy->title,
            'status' => $vacancy->status->value,
            'seats' => ['filled' => self::number($seats->filled ?? 0), 'total' => self::number($seats->total ?? 0)],
            'place' => implode(' · ', array_filter([$center?->name, match ($vacancy->work_mode) {
                WorkMode::Onsite => 'Presencial',
                WorkMode::Hybrid => 'Híbrida',
                WorkMode::Remote => 'Remota',
                null => null,
            }])),
            'salary' => $vacancy->salary_min_cents === null || $vacancy->salary_max_cents === null ? null
                : ['min' => $vacancy->salary_min_cents, 'max' => $vacancy->salary_max_cents, 'unit' => $vacancy->salary_unit],
            'publishedOn' => $vacancy->published_at?->setTimezone(config()->string('app.display_timezone'))->toDateString(),
        ];
    }

    /** «28 nov, 12:00», in the company's clock. */
    private static function moment(CarbonImmutable $at): string
    {
        $local = $at->setTimezone(config()->string('app.display_timezone'));

        return $local->day.' '.self::MONTHS[$local->month - 1].', '.$local->format('H:i');
    }

    /** A column of a raw row, which the database gives untyped. */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function number(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
