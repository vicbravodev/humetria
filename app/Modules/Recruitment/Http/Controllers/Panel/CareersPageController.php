<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Modules\Recruitment\Actions\AddCareersPhoto;
use App\Modules\Recruitment\Actions\RemoveCareersLocation;
use App\Modules\Recruitment\Actions\RemoveCareersPhoto;
use App\Modules\Recruitment\Actions\SaveCareersLocation;
use App\Modules\Recruitment\Actions\SaveCareersPage;
use App\Modules\Recruitment\Http\Requests\CareersImageRequest;
use App\Modules\Recruitment\Http\Requests\CareersLocationRequest;
use App\Modules\Recruitment\Http\Requests\CareersPageRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * The tab «Página de empleos» of the settings: what the company tells candidates, its cover, its team photos and the centers
 * it shows. Whoever configures recruitment writes it; a photo or a center of another company is a 404.
 */
final readonly class CareersPageController
{
    public function update(CareersPageRequest $request, SaveCareersPage $save): RedirectResponse
    {
        $save->handle($request->changes());

        return $this->done('Página de empleos guardada.');
    }

    public function storeCover(CareersImageRequest $request, SaveCareersPage $save): RedirectResponse
    {
        $save->cover($request->upload());

        return $this->done('Foto de portada guardada.');
    }

    public function destroyCover(SaveCareersPage $save): RedirectResponse
    {
        Gate::authorize('manage-recruitment-settings');
        $save->removeCover();

        return $this->done('Foto de portada quitada.');
    }

    public function storePhoto(CareersImageRequest $request, AddCareersPhoto $add): RedirectResponse
    {
        $add->handle($request->upload(), $request->caption());

        return $this->done('Foto agregada.');
    }

    public function destroyPhoto(mixed $tenant, string $photo, RemoveCareersPhoto $remove): RedirectResponse
    {
        Gate::authorize('manage-recruitment-settings');
        $remove->handle($photo);

        return $this->done('Foto quitada.');
    }

    public function storeLocation(CareersLocationRequest $request, SaveCareersLocation $save): RedirectResponse
    {
        $save->handle($request->workCenterId(), $request->publicAddress(), $request->howToGetThere(), $request->photo(), $request->boolean('remove_photo'));

        return $this->done('Centro guardado.');
    }

    public function destroyLocation(mixed $tenant, string $location, RemoveCareersLocation $remove): RedirectResponse
    {
        Gate::authorize('manage-recruitment-settings');
        $remove->handle($location);

        return $this->done('La página ya no muestra ese centro.');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
