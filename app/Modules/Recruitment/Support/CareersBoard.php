<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\WorkMode;
use App\Modules\Recruitment\Models\CareersPage;
use App\Modules\Recruitment\Models\CareersPagePhoto;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * The public careers page of the current company: what it tells candidates (Ajustes › Página de empleos) and its open
 * vacancies, searched and filtered on the server a page at a time. Only what the company wrote reaches the page: a section
 * it left empty comes empty, and the page leaves it out. Reading it creates nothing.
 */
final readonly class CareersBoard
{
    public const int PER_PAGE = 12; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private PublicVacancies $vacancies, private WorkCenters $workCenters, private CareersImages $images) {}

    /**
     * @param  array{q: string, center: string, area: string, mode: string}  $filters
     * @return array<string, mixed>
     */
    public function show(CompanySummary $company, array $filters): array
    {
        $page = CareersPage::query()->first();

        return [
            'seo' => CareersSeo::board($company, $page, $this->cover($page)),
            'company' => $company->tradeName,
            'page' => $this->content($page),
            'vacancies' => $this->list($company, $filters),
            'openCount' => PublicVacancies::open()->count(),
            'filters' => $filters,
            'options' => $this->options(),
            'statement' => PublicVacancies::statement(),
            'privacyNotice' => self::privacyNotice(),
        ];
    }

    /** The company's notice for its candidates, as its settings keep it; null while it never set recruitment up. */
    public static function privacyNotice(): ?string
    {
        $notice = RecruitmentSetting::query()->value('privacy_notice');

        return is_string($notice) && trim($notice) !== '' ? $notice : null;
    }

    public function cover(?CareersPage $page): ?string
    {
        return $page?->cover_path === null ? null : $this->images->url($page->cover_path);
    }

    /** @return array<string, mixed> */
    private function content(?CareersPage $page): array
    {
        return [
            'headline' => $page?->headline,
            'pitch' => $page?->pitch,
            'cover' => $this->cover($page),
            'facts' => $page->facts ?? [],
            'values' => $page->values ?? [],
            'benefits' => $page->benefits ?? [],
            'photos' => CareersPagePhoto::query()->orderBy('position')->orderBy('created_at')->get()
                ->map(fn (CareersPagePhoto $photo): array => ['url' => $this->images->url($photo->path), 'caption' => $photo->caption])->all(),
            'testimonials' => array_map(fn (array $testimonial): array => [
                'text' => $testimonial['text'],
                'name' => $testimonial['name'],
                'role' => $testimonial['role'],
                'tenure' => $testimonial['tenure'],
            ], $page?->publishedTestimonials() ?? []),
            'steps' => self::steps($page),
        ];
    }

    /** @return list<array{title: string, text: string|null, time: string}> */
    public static function steps(?CareersPage $page): array
    {
        return $page->steps ?? RecruitmentDefaults::CAREERS_STEPS;
    }

    /**
     * @param  array{q: string, center: string, area: string, mode: string}  $filters
     * @return LengthAwarePaginator<int, array{title: string, url: string, area: string|null, where: string|null, mode: string|null, schedule: string|null, pay: string|null, publishedOn: string|null}>
     */
    private function list(CompanySummary $company, array $filters): LengthAwarePaginator
    {
        return PublicVacancies::open()
            ->matching(['title'], $filters['q'])
            ->when(Str::isUuid($filters['center']), fn (Builder $query) => $query->where('work_center_id', $filters['center']))
            ->when($filters['area'] !== '', fn (Builder $query) => $query->where('area', $filters['area']))
            ->when(WorkMode::tryFrom($filters['mode']) !== null, fn (Builder $query) => $query->where('work_mode', $filters['mode']))
            ->orderByDesc('published_at')->orderBy('id')
            ->paginate(self::PER_PAGE)->withQueryString()
            ->through(function (Vacancy $vacancy) use ($company): array {
                $card = $this->vacancies->card($vacancy, $company);

                return [
                    'title' => $vacancy->title,
                    'url' => $card->url,
                    'area' => $vacancy->area,
                    'where' => $card->placeName(withState: false),
                    'mode' => $card->mode(),
                    'schedule' => $vacancy->schedule,
                    'pay' => $card->pay(),
                    'publishedOn' => $card->publishedOn(),
                ];
            });
    }

    /**
     * What the filters offer: only the centers, areas and modes some open vacancy has, so no choice ends in an empty list.
     *
     * @return array{centers: list<array{value: string, label: string}>, areas: list<array{value: string, label: string}>, modes: list<array{value: string, label: string}>}
     */
    private function options(): array
    {
        $open = PublicVacancies::open()->get(['work_center_id', 'area', 'work_mode']);
        $centers = array_filter($this->workCenters->all(), fn ($center): bool => $open->contains('work_center_id', $center->id));
        $areas = array_unique(array_filter($open->pluck('area')->all(), fn (mixed $area): bool => is_string($area) && $area !== ''));
        sort($areas);
        $modes = array_filter(WorkMode::cases(), fn (WorkMode $mode): bool => $open->contains('work_mode', $mode));

        return [
            'centers' => array_values(array_map(fn ($center): array => ['value' => $center->id, 'label' => $center->name], $centers)),
            'areas' => array_map(fn (string $area): array => ['value' => $area, 'label' => $area], $areas),
            'modes' => array_values(array_map(fn (WorkMode $mode): array => ['value' => $mode->value, 'label' => $mode->label()], $modes)),
        ];
    }
}
