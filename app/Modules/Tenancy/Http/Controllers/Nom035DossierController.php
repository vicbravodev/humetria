<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\Nom035Dossier;
use App\Support\PrintedDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The NOM-035 dossier of one work center, on screen and as its printed document. `?ready=1` keeps only what the center can
 * show (board V3-Inspeccion). A center that is archived, made up or of another company is a 404.
 */
final class Nom035DossierController extends Controller
{
    public function __invoke(Request $request, Tenant $tenant, string $workCenter, WorkCenters $workCenters, Nom035Dossier $dossier): Response
    {
        $center = $workCenters->findActive($workCenter) ?? abort(404);
        $ready = $request->boolean('ready');

        return Inertia::render('tenancy/nom035-dossier', [
            ...$dossier->build($tenant->slug, $center, $request->user()?->can('view-trauma-screenings') ?? false, $ready),
            'printUrl' => route('tenant.nom035.dossier.print', [$tenant, $center->id, ...($ready ? ['ready' => 1] : [])]),
        ]);
    }

    public function print(Request $request, Tenant $tenant, string $workCenter, WorkCenters $workCenters, Nom035Dossier $dossier, PrintedDocument $document): View
    {
        $center = $workCenters->findActive($workCenter) ?? abort(404);
        $printable = $dossier->printable($tenant->slug, $center, $request->user()?->can('view-trauma-screenings') ?? false, $request->boolean('ready'));

        return view('tenancy.nom035-dossier-print', [
            ...$printable['dossier'],
            // The dossier names no person, so not even who printed it: the audit entry behind the folio says it.
            'sheet' => $document->sheet('N035', $printable['entry'], $center->name, null),
        ]);
    }
}
