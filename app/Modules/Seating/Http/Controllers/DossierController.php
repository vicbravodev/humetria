<?php

declare(strict_types=1);

namespace App\Modules\Seating\Http\Controllers;

use App\Actions\RecordAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Seating\Support\CenterAccess;
use App\Modules\Seating\Support\Dossier;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterProfile;
use App\Support\PrintedDocument;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The dossier of one work center for an inspection, on screen and as its printed document. Owner, hr and the Comisión of the
 * center read it; the viewer gets a 403 and a center the person cannot see is a 404. Every view and every printing goes to the
 * audit trail and the log, with the id of the center only. `?ready=1` keeps only what the center can show (board V3-Inspeccion).
 */
final class DossierController extends Controller
{
    public function show(Request $request, mixed $tenant, string $workCenter, CenterAccess $access, WorkCenters $workCenters, Dossier $dossier, RecordAudit $audit, #[CurrentUser] User $user): Response
    {
        $profile = $this->profile($request, $workCenter, $access, $workCenters);
        $record = ['work_center_id' => $profile->id];
        $audit->handle('seating.dossier_viewed', null, $record);
        Log::info('seating.dossier_viewed', $record);
        $ready = $request->boolean('ready');

        return Inertia::render('seating/dossier', [
            ...$dossier->build($profile, $user->name, $ready),
            'printUrl' => route('tenant.seating.dossier.print', [$tenant, $profile->id, ...($ready ? ['ready' => 1] : [])]),
        ]);
    }

    public function print(Request $request, mixed $tenant, string $workCenter, CenterAccess $access, WorkCenters $workCenters, Dossier $dossier, RecordAudit $audit, PrintedDocument $document, #[CurrentUser] User $user): View
    {
        $profile = $this->profile($request, $workCenter, $access, $workCenters);
        $record = ['work_center_id' => $profile->id];
        $entry = $audit->handle('seating.dossier_printed', null, $record);
        Log::info('seating.dossier_printed', $record);

        return view('seating.dossier-print', [
            ...$dossier->build($profile, $user->name, $request->boolean('ready')),
            // The screen says who generated it, so the sheet does too.
            'sheet' => $document->sheet('SIL', $entry, $profile->name, $user),
        ]);
    }

    private function profile(Request $request, string $workCenter, CenterAccess $access, WorkCenters $workCenters): WorkCenterProfile
    {
        Gate::authorize('assess-seating');
        $center = $access->find($request, $workCenter);

        return $workCenters->profile($center->id) ?? abort(404);
    }
}
