<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\SystemSource;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\CareersLocation;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\CompanySummary;
use Illuminate\Database\Eloquent\Builder;

/**
 * The vacancies of the current company that the public sees: those for people from outside (external or both). Only an
 * open one is shown; the others are found so their page can say they no longer take applications.
 */
final class PublicVacancies
{
    /** @var array<string, VacancyPlace|null> the places read in this request, by work center */
    private array $places = [];

    public function __construct(private readonly WorkCenters $workCenters) {}

    /** @return Builder<Vacancy> */
    public static function open(): Builder
    {
        return Vacancy::query()->where('status', VacancyStatus::Open)->whereIn('audience', [VacancyAudience::External, VacancyAudience::Both]);
    }

    /**
     * Where a person may say they saw a vacancy: the company's active sources, but «Candidato interno», which is not theirs.
     *
     * @return Builder<Source>
     */
    public static function sources(): Builder
    {
        return Source::query()->whereNull('archived_at')->where(fn (Builder $query) => $query->whereNull('system_key')->orWhere('system_key', '!=', SystemSource::InternalCandidate));
    }

    /** By its slug, whatever its status; null when it is only for the company's own people or not this company's. */
    public function find(string $slug): ?Vacancy
    {
        return Vacancy::query()->where('slug', $slug)->whereIn('audience', [VacancyAudience::External, VacancyAudience::Both])->first();
    }

    /** As its card on the list reads it, without its requirements. */
    public function card(Vacancy $vacancy, CompanySummary $company): PublicVacancy
    {
        return new PublicVacancy($vacancy, $company, $this->place($vacancy->work_center_id), [], [], '', self::url($company, $vacancy), self::boardUrl($company));
    }

    /** As its own page, its JSON-LD and its ad read it. */
    public function posting(Vacancy $vacancy, CompanySummary $company): PublicVacancy
    {
        $criteria = JobCriterion::query()->where('vacancy_id', $vacancy->id)->orderBy('position')->get(['text', 'kind']);
        $texts = fn (CriterionKind $kind): array => array_values($criteria->where('kind', $kind)->pluck('text')->map(fn (mixed $text): string => is_string($text) ? $text : '')->all());

        return new PublicVacancy(
            $vacancy,
            $company,
            $this->place($vacancy->work_center_id),
            $texts(CriterionKind::Required),
            $texts(CriterionKind::Preferred),
            self::statement(),
            self::url($company, $vacancy),
            self::boardUrl($company),
        );
    }

    /** The fixed non-discrimination statement of every ad (R6), as the company's settings keep it. */
    public static function statement(): string
    {
        $statement = RecruitmentSetting::query()->value('non_discrimination_statement');

        return is_string($statement) ? $statement : RecruitmentDefaults::NON_DISCRIMINATION;
    }

    public static function url(CompanySummary $company, Vacancy $vacancy): string
    {
        return route('careers.show', [$company->slug, $vacancy->slug]);
    }

    public static function boardUrl(CompanySummary $company): string
    {
        return route('careers.index', $company->slug);
    }

    // ponytail: one profile query per distinct center of a page (a dozen at most); a batch read in WorkCenters if it grows.
    private function place(?string $workCenterId): ?VacancyPlace
    {
        if ($workCenterId === null) {
            return null;
        }

        if (array_key_exists($workCenterId, $this->places)) {
            return $this->places[$workCenterId];
        }

        $profile = $this->workCenters->profile($workCenterId);
        $location = CareersLocation::query()->where('work_center_id', $workCenterId)->first();

        return $this->places[$workCenterId] = $profile === null ? null : new VacancyPlace(
            $profile->name,
            $profile->municipality,
            $profile->state,
            $profile->postalCode,
            $location?->public_address,
            $location?->how_to_get_there,
            $location?->photo_path,
        );
    }
}
