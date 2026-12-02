<?php

declare(strict_types=1);

namespace App\Modules\Complaints\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Complaints\Support\PosterPages;
use App\Modules\Tenancy\Contracts\CompanyBranding;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The poster with the QR of the channel, on screen and as its printed sheet (a poster, not a record: no folio, nothing
 * audited, as the screen). Rotating the code makes the printed one stop working.
 */
final class PosterController extends Controller
{
    public function show(mixed $tenant, PosterPages $pages): Response
    {
        return Inertia::render('complaints/poster', [...$this->poster($pages), 'printUrl' => route('tenant.complaints.poster.print', $tenant)]);
    }

    public function print(mixed $tenant, PosterPages $pages, CompanyBranding $branding): View
    {
        return view('complaints.poster-print', [...$this->poster($pages), 'brand' => $branding->current() ?? abort(404)]);
    }

    /** @return array<string, mixed> */
    private function poster(PosterPages $pages): array
    {
        Gate::authorize('manage-complaint-channel');

        return $pages->show() ?? abort(404);
    }
}
