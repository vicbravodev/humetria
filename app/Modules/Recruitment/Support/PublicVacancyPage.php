<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\SystemSource;
use App\Modules\Recruitment\Models\CareersPage;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyOpening;
use App\Modules\Recruitment\Models\VacancyQuestion;
use App\Modules\Tenancy\Data\CompanySummary;

/**
 * The public page of one open vacancy: its facts, what it asks and offers, where it is done, the process with its own
 * steps, and what its form asks (applying is Tarea 13's). Every section the company left empty comes empty or null, and
 * the page leaves it out.
 */
final readonly class PublicVacancyPage
{
    public function __construct(private PublicVacancies $vacancies, private CareersImages $images) {}

    /** @return array<string, mixed> */
    public function show(Vacancy $vacancy, CompanySummary $company): array
    {
        $posting = $this->vacancies->posting($vacancy, $company);
        $page = CareersPage::query()->first();
        $placePhoto = $posting->place?->photoPath === null ? null : $this->images->url($posting->place->photoPath);
        $cover = $page?->cover_path === null ? $placePhoto : $this->images->url($page->cover_path);

        return [
            'seo' => CareersSeo::vacancy($posting, $cover),
            'company' => $company->tradeName,
            'boardUrl' => $posting->boardUrl,
            'cover' => $cover,
            'vacancy' => [
                'title' => $vacancy->title,
                'area' => $vacancy->area,
                'publishedOn' => $posting->publishedOn(),
                'openings' => VacancyOpening::query()->where('vacancy_id', $vacancy->id)->where('status', 'open')->count(),
                'summary' => $vacancy->description,
                'facts' => [
                    'salary' => $posting->salary(),
                    'salaryUnit' => $posting->salaryUnit() === null ? null : $posting->salaryUnit().', antes de impuestos',
                    'place' => $posting->placeName(),
                    'schedule' => $vacancy->schedule,
                    'mode' => $posting->mode(),
                    'contract' => $posting->contract(),
                ],
                'dailyTasks' => $vacancy->daily_tasks,
                'required' => $posting->required,
                'desirable' => $posting->preferred,
                'benefits' => $vacancy->benefits,
                'where' => $this->where($posting, $cover === $placePhoto ? null : $placePhoto),
                'steps' => self::steps($page, $vacancy),
                'url' => $posting->url,
            ],
            'share' => ['whatsapp' => 'https://wa.me/?text='.rawurlencode("{$vacancy->title} en {$company->tradeName}: {$posting->url}")],
            'form' => $this->form($vacancy),
            'statement' => $posting->statement,
            'privacyNotice' => CareersBoard::privacyNotice(),
        ];
    }

    /** @return array{photo: string|null, address: string|null, howToGetThere: string|null, reportsTo: string|null, team: string|null}|null */
    private function where(PublicVacancy $posting, ?string $photo): ?array
    {
        $team = $posting->vacancy->team_size;
        $where = [
            'photo' => $photo,
            'address' => $posting->place?->publicAddress,
            'howToGetThere' => $posting->place?->howToGetThere,
            'reportsTo' => $posting->vacancy->reports_to,
            'team' => $team === null ? null : ($team === 1 ? '1 persona' : "{$team} personas"),
        ];

        return array_filter($where) === [] ? null : $where;
    }

    /**
     * The company's steps, with the vacancy's own (a practical test) before the last one, which is the offer.
     *
     * @return list<array{title: string, text: string|null, time: string}>
     */
    private static function steps(?CareersPage $page, Vacancy $vacancy): array
    {
        $steps = CareersBoard::steps($page);
        $own = array_map(fn (array $step): array => ['title' => $step['title'], 'text' => null, 'time' => $step['time']], $vacancy->extra_steps);
        $last = array_pop($steps);

        return $last === null ? $own : [...$steps, ...$own, $last];
    }

    /**
     * What the form asks, for Tarea 13 to send: the vacancy's questions, where the person saw it, and the consents.
     *
     * @return array<string, mixed>
     */
    private function form(Vacancy $vacancy): array
    {
        $setting = RecruitmentSetting::query()->first();
        $months = $setting?->talent_pool_months;

        return [
            'questions' => VacancyQuestion::query()->where('vacancy_id', $vacancy->id)->orderBy('position')->get()
                ->map(fn (VacancyQuestion $question): array => ['id' => $question->id, 'text' => $question->text, 'type' => $question->type->value, 'options' => $question->options ?? []])->all(),
            'sources' => Source::query()->whereNull('archived_at')->where(fn ($query) => $query->whereNull('system_key')->orWhere('system_key', '!=', SystemSource::InternalCandidate))
                ->orderBy('position')->get(['id', 'name'])->map(fn (Source $source): array => ['value' => $source->id, 'label' => $source->name])->all(),
            'talentPool' => $months === null ? null : ($months % 12 === 0 ? self::count(intdiv($months, 12), 'año', 'años') : self::count($months, 'mes', 'meses')),
            'ai' => $vacancy->ai_enabled && ($setting->ai_enabled ?? false),
        ];
    }

    private static function count(int $n, string $one, string $many): string
    {
        return $n === 1 ? "1 {$one}" : "{$n} {$many}";
    }
}
