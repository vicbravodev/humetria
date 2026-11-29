<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Models\CareersLocation;
use App\Modules\Recruitment\Support\CareersImages;
use Illuminate\Support\Facades\Log;

/** The careers page stops showing a center: its address and its photo go, the center stays. Another company's is a 404. */
final readonly class RemoveCareersLocation
{
    public function __construct(private CareersImages $images) {}

    public function handle(string $locationId): void
    {
        $location = CareersLocation::query()->findOrFail($locationId);
        $location->delete();
        $this->images->delete($location->photo_path);
        Log::info('recruitment.careers_location_removed', ['location_id' => $location->id]);
    }
}
