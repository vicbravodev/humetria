<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Models\CareersLocation;
use App\Modules\Recruitment\Support\CareersImages;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Throwable;

/**
 * A work center as the careers page shows it: its public address, how to get there and its photo, one per center. Saving
 * a center again changes what it had. Only a center in use of the company: Tenancy says which, by its contract. A new photo
 * is stored first and the old one goes only once the row holds the new one. The address is never logged.
 */
final readonly class SaveCareersLocation
{
    public function __construct(private CurrentTenant $tenant, private WorkCenters $centers, private CareersImages $images) {}

    /**
     * @throws ValidationException when the center is archived or not the company's, or the photo is refused.
     */
    public function handle(string $workCenterId, string $publicAddress, ?string $howToGetThere, ?SplFileInfo $photo = null, bool $removePhoto = false): CareersLocation
    {
        if ($this->centers->findActive($workCenterId) === null) {
            throw ValidationException::withMessages(['work_center_id' => 'Elige un centro de trabajo activo.']);
        }

        $location = CareersLocation::query()->firstOrNew(['work_center_id' => $workCenterId], ['tenant_id' => $this->tenant->id()]);
        $old = $location->photo_path;
        $new = $photo === null ? null : $this->images->put($photo, $this->tenant->id(), 'location');
        $location->fill(['public_address' => trim($publicAddress), 'how_to_get_there' => $howToGetThere, 'photo_path' => $new ?? ($removePhoto ? null : $old)]);

        try {
            DB::transaction(fn (): bool => $location->save());
        } catch (Throwable $failure) {
            $this->images->delete($new);

            throw $failure;
        }

        if ($location->photo_path !== $old) {
            $this->images->delete($old);
        }

        Log::info('recruitment.careers_location_saved', ['location_id' => $location->id, 'photo' => $location->photo_path !== null]);

        return $location;
    }
}
