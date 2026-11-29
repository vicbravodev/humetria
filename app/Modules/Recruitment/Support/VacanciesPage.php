<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Enums\VacancyOrigin;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Enums\WorkMode;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyOpening;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The vacancies of the company by tab (open ones, paused included; drafts; closed), searched by title and narrowed to a
 * center, a page at a time. Each row counts its active applications by the six types of stage (two interview stages add
 * up in one column) and its openings, each in one query for the whole page.
 *
 * @phpstan-type VacancyRow array{id: string, title: string, status: string, where: string, seats: array{filled: int, total: int}, stages: array<string, int>, todo: string|null, publishedOn: string|null, closedOn: string|null}
 */
final readonly class VacanciesPage
{
    public const int PER_PAGE = 20;

    /** The tabs and the states each shows; the first is the default. */
    private const array TABS = [
        'open' => [VacancyStatus::Open, VacancyStatus::Paused],
        'draft' => [VacancyStatus::Draft],
        'closed' => [VacancyStatus::Closed],
    ];

    public function __construct(private WorkCenters $workCenters) {}

    /**
     * @return array<string, mixed>
     */
    public function show(string $tab, string $search, string $center): array
    {
        $tab = array_key_exists($tab, self::TABS) ? $tab : 'open';
        $centers = [];

        foreach ($this->workCenters->all() as $summary) {
            $centers[$summary->id] = $summary;
        }

        $byStatus = [];

        foreach (Vacancy::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->get() as $row) {
            $byStatus[self::text($row->status)] = self::number($row->total);
        }

        $filter = $center !== '' && isset($centers[$center]) ? $centers[$center] : null;

        return [
            'tab' => $tab,
            'counts' => array_map(fn (array $statuses): int => self::sum($byStatus, $statuses), self::TABS),
            'summary' => ['openVacancies' => self::sum($byStatus, self::TABS['open']), 'seatsToFill' => $this->seatsToFill()],
            'filters' => ['q' => $search, 'center' => $filter === null ? null : ['value' => $filter->id, 'label' => $filter->name]],
            'vacancies' => $this->rows($tab, $search, $filter?->id, $centers),
        ];
    }

    /** The openings still open in the vacancies that take applications or are paused. */
    private function seatsToFill(): int
    {
        return VacancyOpening::query()->where('status', 'open')
            ->whereIn('vacancy_id', Vacancy::query()->select('id')->whereIn('status', [VacancyStatus::Open, VacancyStatus::Paused]))
            ->count();
    }

    /**
     * @param  array<string, WorkCenterSummary>  $centers
     * @return LengthAwarePaginator<int, VacancyRow>
     */
    private function rows(string $tab, string $search, ?string $center, array $centers): LengthAwarePaginator
    {
        $query = Vacancy::query()->whereIn('status', self::TABS[$tab])->matching(['title'], $search)->when($center !== null, fn ($query) => $query->where('work_center_id', $center));
        $page = match ($tab) {
            'open' => $query->orderBy('published_at'),
            'draft' => $query->orderByDesc('created_at'),
            default => $query->orderByDesc('closed_at'),
        };
        $page = $page->orderBy('created_at')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();
        $ids = $page->getCollection()->map(fn (Vacancy $vacancy): string => $vacancy->id)->all();
        $ids = array_values($ids);
        $stages = $this->stageCounts($ids);
        $seats = $this->seats($ids);

        return $page->through(fn (Vacancy $vacancy): array => [
            'id' => $vacancy->id,
            'title' => $vacancy->title,
            'status' => $vacancy->status->value,
            'where' => $this->where($vacancy, $centers),
            'seats' => $seats[$vacancy->id] ?? ['filled' => 0, 'total' => 0],
            'stages' => $stages[$vacancy->id] ?? self::emptyStages(),
            'todo' => $this->todo($vacancy, $stages[$vacancy->id][StageType::Applied->value] ?? 0),
            'publishedOn' => $vacancy->published_at?->setTimezone(config()->string('app.display_timezone'))->toDateString(),
            'closedOn' => $vacancy->closed_at?->setTimezone(config()->string('app.display_timezone'))->toDateString(),
        ]);
    }

    /**
     * The active applications of the page by vacancy and type of stage, in one query.
     *
     * @param  list<string>  $ids
     * @return array<string, array<string, int>>
     */
    private function stageCounts(array $ids): array
    {
        $counts = [];
        $rows = Application::query()->toBase()
            ->join('pipeline_stages', 'pipeline_stages.id', '=', 'applications.pipeline_stage_id')
            ->whereIn('applications.vacancy_id', $ids)
            ->where('applications.disposition', Disposition::Active->value)
            ->groupBy('applications.vacancy_id', 'pipeline_stages.type')
            ->selectRaw('applications.vacancy_id, pipeline_stages.type, count(*) as total')
            ->get();

        foreach ($rows as $row) {
            $vacancy = self::text($row->vacancy_id);
            $counts[$vacancy] ??= self::emptyStages();
            $counts[$vacancy][self::text($row->type)] = self::number($row->total);
        }

        return $counts;
    }

    /**
     * The openings of the page by vacancy: how many there are (the cancelled ones aside) and how many are filled.
     *
     * @param  list<string>  $ids
     * @return array<string, array{filled: int, total: int}>
     */
    private function seats(array $ids): array
    {
        $seats = [];
        $rows = VacancyOpening::query()->toBase()->whereIn('vacancy_id', $ids)->where('status', '!=', 'cancelled')
            ->groupBy('vacancy_id')->selectRaw("vacancy_id, count(*) as total, count(*) filter (where status = 'filled') as filled")->get();

        foreach ($rows as $row) {
            $seats[self::text($row->vacancy_id)] = ['filled' => self::number($row->filled), 'total' => self::number($row->total)];
        }

        return $seats;
    }

    /**
     * How many vacancies are in those states.
     *
     * @param  array<string, int>  $byStatus
     * @param  array<VacancyStatus>  $statuses
     */
    private static function sum(array $byStatus, array $statuses): int
    {
        return array_sum(array_map(fn (VacancyStatus $status): int => $byStatus[$status->value] ?? 0, $statuses));
    }

    /** A column of a grouped row, which the database gives untyped. */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function number(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /** @return array<string, int> */
    private static function emptyStages(): array
    {
        return array_fill_keys(array_column(StageType::cases(), 'value'), 0);
    }

    /**
     * «CEDIS Escobedo · Presencial · Abierta por RH»: the center, the mode and where it came from (or that only the people of
     * the company see it).
     *
     * @param  array<string, WorkCenterSummary>  $centers
     */
    private function where(Vacancy $vacancy, array $centers): string
    {
        return implode(' · ', array_filter([
            $vacancy->work_center_id === null ? null : ($centers[$vacancy->work_center_id]->name ?? null),
            match ($vacancy->work_mode) {
                WorkMode::Onsite => 'Presencial',
                WorkMode::Hybrid => 'Híbrida',
                WorkMode::Remote => 'Remota',
                null => null,
            },
            match (true) {
                $vacancy->audience === VacancyAudience::Internal => 'Solo interna',
                $vacancy->origin === VacancyOrigin::Requisition => 'De una requisición',
                default => 'Abierta por RH',
            },
        ]));
    }

    /** What the vacancy waits for, if anything: its range before it can open, or the applications nobody has looked at. */
    private function todo(Vacancy $vacancy, int $applied): ?string
    {
        return match (true) {
            $vacancy->status === VacancyStatus::Closed => null,
            $vacancy->salary_min_cents === null => 'Falta el rango salarial',
            $applied > 0 => "{$applied} por revisar",
            default => null,
        };
    }
}
