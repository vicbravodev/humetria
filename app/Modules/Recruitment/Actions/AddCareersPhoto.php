<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Models\CareersPagePhoto;
use App\Modules\Recruitment\Support\CareersImages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Throwable;

/**
 * A photo of the team or of a place for the careers page, with its caption: six at most. The page's row is held while the
 * photos are counted, so two uploads at once never make a seventh. The caption is never logged.
 */
final readonly class AddCareersPhoto
{
    public const int MAX = 6; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private SaveCareersPage $pages, private CareersImages $images) {}

    /**
     * @throws ValidationException when the company already has six, or the image is refused.
     */
    public function handle(SplFileInfo $file, string $caption): CareersPagePhoto
    {
        $page = $this->pages->page();

        return DB::transaction(function () use ($page, $file, $caption): CareersPagePhoto {
            $page->newQuery()->whereKey($page->id)->lockForUpdate()->first();
            $count = CareersPagePhoto::query()->count();

            if ($count >= self::MAX) {
                throw ValidationException::withMessages(['photo' => 'Ya tienes 6 fotos del equipo. Quita una para subir otra.']);
            }

            $path = $this->images->put($file, $page->tenant_id, 'team');

            try {
                $photo = CareersPagePhoto::query()->create(['tenant_id' => $page->tenant_id, 'path' => $path, 'caption' => trim($caption), 'position' => (CareersPagePhoto::query()->orderByDesc('position')->first()->position ?? -1) + 1]);
            } catch (Throwable $failure) {
                $this->images->delete($path);

                throw $failure;
            }

            Log::info('recruitment.careers_photo_added', ['photo_id' => $photo->id, 'photos' => $count + 1]);

            return $photo;
        });
    }
}
