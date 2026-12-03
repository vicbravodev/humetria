<?php

declare(strict_types=1);

namespace App\Modules\Telework\Http\Controllers;

use App\Actions\RecordAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Telework\Support\CommitteeGate;
use App\Modules\Telework\Support\Dossier;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterProfile;
use App\Support\PrintedDocument;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The dossier of one work center for a STPS inspection, on screen and as its printed document. Owner, hr and the Comisión
 * assigned to the center read it; the viewer, another center's Comisión, another company and a made-up center are all a 404.
 * Every view and every printing is audited and logged, with the center's id only. `?ready=1` keeps only what the center can
 * show (board V3-Inspeccion).
 */
final class DossierController extends Controller
{
    public function show(Request $request, mixed $tenant, string $workCenter, WorkCenters $workCenters, CommitteeGate $gate, Dossier $dossier, RecordAudit $audit, #[CurrentUser] User $user): Response
    {
        $profile = $this->profile($workCenter, $workCenters, $gate, $user);
        $record = ['work_center_id' => $profile->id];
        $audit->handle('telework.dossier_viewed', null, $record);
        Log::info('telework.dossier_viewed', $record);
        $ready = $request->boolean('ready');

        return Inertia::render('telework/dossier', [
            ...$dossier->build($tenant, $profile, $user->name, Gate::allows('manage-telework'), $ready),
            'printUrl' => route('tenant.telework.dossier.print', [$tenant, $profile->id, ...($ready ? ['ready' => 1] : [])]),
        ]);
    }

    public function print(Request $request, mixed $tenant, string $workCenter, WorkCenters $workCenters, CommitteeGate $gate, Dossier $dossier, RecordAudit $audit, PrintedDocument $document, #[CurrentUser] User $user): View
    {
        $profile = $this->profile($workCenter, $workCenters, $gate, $user);
        $record = ['work_center_id' => $profile->id];
        $entry = $audit->handle('telework.dossier_printed', null, $record);
        Log::info('telework.dossier_printed', $record);

        return view('telework.dossier-print', [
            ...$dossier->build($tenant, $profile, $user->name, Gate::allows('manage-telework'), $request->boolean('ready'), onPaper: true),
            // The screen says who generated it, so the sheet does too.
            'sheet' => $document->sheet('N037', $entry, $profile->name, $user),
        ]);
    }

    private function profile(string $workCenter, WorkCenters $workCenters, CommitteeGate $gate, User $user): WorkCenterProfile
    {
        Gate::authorize('view-telework');
        $profile = Str::isUuid($workCenter) && $workCenters->findActive($workCenter) !== null ? $workCenters->profile($workCenter) : null;
        abort_if($profile === null || ! (Gate::allows('manage-telework') || $gate->isMember($user->id, $profile->id)), 404);

        return $profile;
    }
}
