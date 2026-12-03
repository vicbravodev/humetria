<?php

declare(strict_types=1);

namespace App\Modules\Disclosure\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Disclosure\Support\PosterPages;
use App\Modules\Tenancy\Contracts\CompanyBranding;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The poster with the link and the QR of the page of the workers, on screen and as its printed sheet (a poster, not a record: no
 * folio). Seeing it and printing it go to the trail. Replacing the link makes the printed one stop working.
 */
final class PosterController extends Controller
{
    /** With `center`, the poster of that center; one that is not in use or not the company's is the same 404. */
    public function show(Request $request, mixed $tenant, PosterPages $pages, WorkCenters $workCenters): Response
    {
        $center = $this->center($request, $workCenters);

        return Inertia::render('disclosure/poster', [
            ...$this->poster($pages, $center, printed: false),
            'printUrl' => route('tenant.disclosure.page.poster.print', [$tenant, ...($center === null ? [] : ['center' => $center->id])]),
        ]);
    }

    public function print(Request $request, PosterPages $pages, WorkCenters $workCenters, CompanyBranding $branding): View
    {
        $center = $this->center($request, $workCenters);

        return view('disclosure.poster-print', [...$this->poster($pages, $center, printed: true), 'brand' => $branding->current() ?? abort(404)]);
    }

    private function center(Request $request, WorkCenters $workCenters): ?WorkCenterSummary
    {
        Gate::authorize('manage-disclosure');
        $id = $request->string('center')->toString();
        $center = $id === '' ? null : (Str::isUuid($id) ? $workCenters->findActive($id) : null);

        return $id !== '' && $center === null ? abort(404) : $center;
    }

    /** @return array{company: string, center: array{id: string, name: string}|null, url: string, qr: string, active: bool, channel: bool, today: string} */
    private function poster(PosterPages $pages, ?WorkCenterSummary $center, bool $printed): array
    {
        try {
            return $pages->show($center, $printed);
        } catch (ModelNotFoundException) {
            abort(404);
        }
    }
}
