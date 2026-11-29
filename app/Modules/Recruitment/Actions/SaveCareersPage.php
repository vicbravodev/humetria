<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Models\CareersPage;
use App\Modules\Recruitment\Support\CareersImages;
use App\Modules\Recruitment\Support\CareersPageChanges;
use App\Modules\Recruitment\Support\RecruitmentDefaults;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use SplFileInfo;
use Throwable;

/**
 * The company writes its careers page: the sections it sends, each whole, and its cover. The page is created with the
 * default steps the first time anyone reads or writes it. A testimonial keeps the date its person gave consent while
 * consent stays and its words and name do not change; new words, a new name or new consent take today's date, and no
 * consent leaves it unpublished. The log names the sections, never what they say.
 */
final readonly class SaveCareersPage
{
    public function __construct(private CurrentTenant $tenant, private CareersImages $images) {}

    /** The company's page, created with the default steps when it has none. */
    public function page(): CareersPage
    {
        return CareersPage::query()->first()
            ?? CareersPage::query()->createOrFirst(['tenant_id' => $this->tenant->id()], ['facts' => [], 'values' => [], 'benefits' => [], 'steps' => RecruitmentDefaults::CAREERS_STEPS, 'testimonials' => []]);
    }

    public function handle(CareersPageChanges $changes): CareersPage
    {
        $page = $this->page();
        $page->fill(array_filter([
            ...($changes->proposal ?? []),
            'facts' => $changes->facts,
            'values' => $changes->values,
            'benefits' => $changes->benefits,
            'steps' => $changes->steps,
            'testimonials' => $changes->testimonials === null ? null : $this->testimonials($page, $changes->testimonials),
        ], fn (mixed $value, string $key): bool => $value !== null || in_array($key, ['headline', 'pitch'], true), ARRAY_FILTER_USE_BOTH));

        $sections = array_values(array_unique(array_map(fn (string $column): string => in_array($column, ['headline', 'pitch'], true) ? 'proposal' : $column, array_keys($page->getDirty()))));
        $page->save();
        Log::info('recruitment.careers_page_updated', ['sections' => $sections]);

        return $page;
    }

    /**
     * Stores the new cover and only then forgets the old one, so a failed write never leaves the page without either.
     *
     * @throws Throwable when the image is refused or cannot be stored.
     */
    public function cover(SplFileInfo $file): CareersPage
    {
        $page = $this->page();
        $path = $this->images->put($file, $page->tenant_id, 'cover', 'cover');
        $old = $page->cover_path;

        try {
            DB::transaction(fn (): bool => $page->update(['cover_path' => $path]));
        } catch (Throwable $failure) {
            $this->images->delete($path);

            throw $failure;
        }

        $this->images->delete($old);
        Log::info('recruitment.careers_cover_changed');

        return $page;
    }

    public function removeCover(): CareersPage
    {
        $page = $this->page();
        $old = $page->cover_path;
        $page->update(['cover_path' => null]);
        $this->images->delete($old);
        Log::info('recruitment.careers_cover_removed');

        return $page;
    }

    /**
     * @param  list<array{id: string|null, text: string, name: string, role: string, tenure: string|null, consent: bool}>  $sent
     * @return list<array{id: string, text: string, name: string, role: string, tenure: string|null, consent_at: string|null}>
     */
    private function testimonials(CareersPage $page, array $sent): array
    {
        $before = array_column($page->testimonials, null, 'id');

        return array_map(function (array $testimonial) use ($before): array {
            $old = $before[$testimonial['id'] ?? ''] ?? null;
            $same = $old !== null && $old['text'] === $testimonial['text'] && $old['name'] === $testimonial['name'];

            return [
                'id' => $old['id'] ?? Str::uuid()->toString(),
                'text' => $testimonial['text'],
                'name' => $testimonial['name'],
                'role' => $testimonial['role'],
                'tenure' => $testimonial['tenure'],
                'consent_at' => match (true) { // @pest-mutate-ignore: TrueToFalse
                    ! $testimonial['consent'] => null,
                    $same && $old['consent_at'] !== null => $old['consent_at'],
                    default => now()->toIso8601String(),
                },
            ];
        }, $sent);
    }
}
