<?php

declare(strict_types=1);

namespace App\Modules\Seating\Http\Controllers;

use App\Actions\RecordAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Seating\Models\SeatingProfile;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Seating\Support\CenterAccess;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Support\PrintedDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The certificate that Ley Silla does not apply to a work center (rediseño v2, decisiones A2 y D6), on screen and as its printed
 * sheet: only where it declared that nobody works standing and no standing position has been registered since. A center the
 * person may not see, of another company or made up is a 404.
 */
final class CertificateController extends Controller
{
    public function show(Request $request, mixed $tenant, string $workCenter, CenterAccess $access, WorkCenters $workCenters): Response
    {
        $certificate = $this->certificate($request, $workCenter, $access, $workCenters);

        return Inertia::render('seating/certificate', [
            ...$certificate,
            'printUrl' => route('tenant.seating.certificate.print', [$tenant, $certificate['workCenter']['id']]),
        ]);
    }

    public function print(Request $request, mixed $tenant, string $workCenter, CenterAccess $access, WorkCenters $workCenters, RecordAudit $audit, PrintedDocument $document): View
    {
        $certificate = $this->certificate($request, $workCenter, $access, $workCenters);
        $record = ['work_center_id' => $certificate['workCenter']['id']];
        $entry = $audit->handle('seating.certificate_printed', null, $record);
        Log::info('seating.certificate_printed', $record);

        return view('seating.certificate-print', [
            ...$certificate,
            // It names who declared, never who printed it: the audit entry behind the folio says that.
            'sheet' => $document->sheet('SIL', $entry, $certificate['workCenter']['name'], null),
        ]);
    }

    /**
     * @return array{workCenter: array{id: string, name: string, legalName: string, rfc: string, address: string}, declaredOn: string, declaredBy: string|null}
     */
    private function certificate(Request $request, string $workCenter, CenterAccess $access, WorkCenters $workCenters): array
    {
        Gate::authorize('view-seating');
        $center = $access->find($request, $workCenter);
        $declared = SeatingProfile::query()->where('work_center_id', $center->id)->where('no_standing_positions', true)->first(['declared_by', 'declared_on']);
        $positions = StandingPosition::query()->where('work_center_id', $center->id)->exists();
        $profile = $workCenters->profile($center->id);
        abort_if($declared === null || $positions || $profile === null, 404);

        return [
            'workCenter' => ['id' => $profile->id, 'name' => $profile->name, 'legalName' => $profile->legalName, 'rfc' => $profile->rfc, 'address' => $profile->address],
            'declaredOn' => $declared->declared_on->isoFormat('D [de] MMMM [de] YYYY'),
            'declaredBy' => User::query()->find($declared->declared_by, ['id', 'name'])?->name,
        ];
    }
}
