<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Actions\SaveCareersPage;
use App\Modules\Recruitment\Models\CareersLocation;
use App\Modules\Recruitment\Models\CareersPage;
use App\Modules\Recruitment\Models\CareersPagePhoto;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The tab «Página de empleos» of the settings: the content as HR wrote it (testimonials without consent included, each
 * saying whether it is published), how many of the seven sections have content, the team photos (six at most) and the
 * centers it shows, a page at a time, named through Tenancy's contract.
 *
 * @phpstan-type LocationRow array{id: string, center: array{value: string, label: string}, publicAddress: string, howToGetThere: string|null, photoUrl: string|null}
 */
final readonly class CareersSettingsPage
{
    public const int PER_PAGE = 15;

    public function __construct(private SaveCareersPage $pages, private CareersImages $images, private WorkCenters $centers) {}

    /**
     * @return array<string, mixed>
     */
    public function show(): array
    {
        $page = $this->pages->page();
        $photos = CareersPagePhoto::query()->orderBy('position')->get();

        return [
            'careers' => [
                'headline' => $page->headline,
                'pitch' => $page->pitch,
                'facts' => $page->facts,
                'values' => $page->values,
                'benefits' => $page->benefits,
                'steps' => $page->steps,
                'testimonials' => array_map(fn (array $testimonial): array => [
                    'id' => $testimonial['id'], 'text' => $testimonial['text'], 'name' => $testimonial['name'], 'role' => $testimonial['role'],
                    'tenure' => $testimonial['tenure'], 'consentAt' => $testimonial['consent_at'],
                ], $page->testimonials),
                'coverUrl' => $page->cover_path === null ? null : $this->images->url($page->cover_path),
                'sections' => $page->sectionsWithContent($photos->count()),
                'totalSections' => CareersPage::SECTIONS,
            ],
            'careersPhotos' => $photos->map(fn (CareersPagePhoto $photo): array => ['id' => $photo->id, 'caption' => $photo->caption, 'url' => $this->images->url($photo->path)])->all(),
            'careersLocations' => $this->locations(),
        ];
    }

    /** @return LengthAwarePaginator<int, LocationRow> */
    private function locations(): LengthAwarePaginator
    {
        $names = array_column(array_map(fn (WorkCenterSummary $center): array => ['id' => $center->id, 'name' => $center->name], $this->centers->all()), 'name', 'id');

        return CareersLocation::query()->orderBy('created_at')->orderBy('id')->paginate(self::PER_PAGE, pageName: 'locations')->withQueryString()
            ->through(fn (CareersLocation $location): array => [
                'id' => $location->id,
                'center' => ['value' => $location->work_center_id, 'label' => $names[$location->work_center_id] ?? ''],
                'publicAddress' => $location->public_address,
                'howToGetThere' => $location->how_to_get_there,
                'photoUrl' => $location->photo_path === null ? null : $this->images->url($location->photo_path),
            ]);
    }
}
