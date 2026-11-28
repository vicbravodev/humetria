<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Models\CareersPagePhoto;
use App\Modules\Recruitment\Support\CareersImages;
use Illuminate\Support\Facades\Log;

/** A team photo leaves the careers page and its file leaves the disk, giving back its storage. Another company's is a 404. */
final readonly class RemoveCareersPhoto
{
    public function __construct(private CareersImages $images) {}

    public function handle(string $photoId): void
    {
        $photo = CareersPagePhoto::query()->findOrFail($photoId);
        $photo->delete();
        $this->images->delete($photo->path);
        Log::info('recruitment.careers_photo_removed', ['photo_id' => $photo->id]);
    }
}
