<?php

declare(strict_types=1);

namespace App\Modules\Seating\Http\Controllers;

use App\Actions\RecordAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Seating\Models\SeatingProfile;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Seating\Support\CenterAccess;
use App\Modules\Seating\Support\CertificateSignableSource;
use App\Modules\Signatures\Contracts\SignatureRecords;
use App\Modules\Signatures\Data\Signer;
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
 * person may not see, of another company or made up is a 404. Whoever declared signs it with the account's key, as a step
 * apart (spec «Firma por documento» §7); signed, it shows its acta's level and folio.
 */
final class CertificateController extends Controller
{
    public function show(Request $request, mixed $tenant, string $workCenter, CenterAccess $access, WorkCenters $workCenters, SignatureRecords $records, CertificateSignableSource $source): Response
    {
        $certificate = $this->certificate($request, $workCenter, $access, $workCenters, $records);
        $reference = $certificate['profileId'];
        $asked = $source->find(CertificateSignableSource::KIND, $reference, Signer::account($access->userId($request))) !== null;

        return Inertia::render('seating/certificate', [
            ...$certificate,
            'printUrl' => route('tenant.seating.certificate.print', [$tenant, $certificate['workCenter']['id']]),
            'signUrl' => $asked ? route('tenant.signatures.show', ['tenant' => $tenant, 'kind' => CertificateSignableSource::KIND, 'reference' => $reference]) : null,
        ]);
    }

    public function print(Request $request, mixed $tenant, string $workCenter, CenterAccess $access, WorkCenters $workCenters, SignatureRecords $records, RecordAudit $audit, PrintedDocument $document): View
    {
        $certificate = $this->certificate($request, $workCenter, $access, $workCenters, $records);
        $record = ['work_center_id' => $certificate['workCenter']['id']];
        $entry = $audit->handle('seating.certificate_printed', null, $record);
        Log::info('seating.certificate_printed', $record);

        return view('seating.certificate-print', [
            ...$certificate,
            'statement' => CertificateSignableSource::STATEMENT,
            // It names who declared, never who printed it: the audit entry behind the folio says that.
            'sheet' => $document->sheet('SIL', $entry, $certificate['workCenter']['name'], null),
        ]);
    }

    /**
     * @return array{profileId: string, workCenter: array{id: string, name: string, legalName: string, rfc: string, address: string}, declaredOn: string, declaredBy: string|null, acta: array{folio: string, levelLabel: string, signedAt: string, actaUrl: string}|null}
     */
    private function certificate(Request $request, string $workCenter, CenterAccess $access, WorkCenters $workCenters, SignatureRecords $records): array
    {
        Gate::authorize('view-seating');
        $center = $access->find($request, $workCenter);
        $declared = SeatingProfile::query()->where('work_center_id', $center->id)->where('no_standing_positions', true)->first(['id', 'declared_by', 'declared_on', 'certificate_signature_id']);
        $positions = StandingPosition::query()->where('work_center_id', $center->id)->exists();
        $profile = $workCenters->profile($center->id);
        abort_if($declared === null || $positions || $profile === null, 404);

        $acta = $declared->certificate_signature_id === null ? null : ($records->summaries([$declared->certificate_signature_id])[$declared->certificate_signature_id] ?? null);

        return [
            'profileId' => $declared->id,
            'workCenter' => ['id' => $profile->id, 'name' => $profile->name, 'legalName' => $profile->legalName, 'rfc' => $profile->rfc, 'address' => $profile->address],
            'declaredOn' => $declared->declared_on->isoFormat('D [de] MMMM [de] YYYY'),
            'declaredBy' => User::query()->find($declared->declared_by, ['id', 'name'])?->name,
            // The level and the folio of its acta, never its text nor its stroke.
            'acta' => $acta === null ? null : ['folio' => $acta->folio, 'levelLabel' => $acta->levelLabel, 'signedAt' => $acta->signedAt, 'actaUrl' => route('tenant.signatures.print', [$request->route('tenant'), $acta->id])],
        ];
    }
}
