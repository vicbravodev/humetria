<?php

declare(strict_types=1);

namespace App\Modules\Telework\Http\Controllers;

use App\Actions\RecordAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Signatures\Contracts\SignatureRecords;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Telework\Enums\TeleworkerStatus;
use App\Modules\Telework\Models\Teleworker;
use App\Modules\Telework\Models\TeleworkProfile;
use App\Modules\Telework\Support\CertificateSignableSource;
use App\Modules\Telework\Support\VisibleCenters;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Support\PrintedDocument;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The certificate that NOM-037 does not apply to a work center (rediseño v2, decisiones A2 y D6), on screen and as its printed
 * sheet: only where it declared that nobody works away more than 40 % of their time and nobody has been registered since. A
 * center the person may not see, of another company or made up is a 404. Whoever declared signs it with the account's key, as a
 * step apart (spec «Firma por documento» §7); signed, it shows its acta's level and folio.
 */
final class CertificateController extends Controller
{
    public function show(mixed $tenant, string $workCenter, WorkCenters $workCenters, VisibleCenters $visible, SignatureRecords $records, CertificateSignableSource $source, #[CurrentUser] User $user): Response
    {
        $certificate = $this->certificate($tenant, $workCenter, $workCenters, $visible, $records, $user);
        $reference = $certificate['profileId'];
        $asked = $source->find(CertificateSignableSource::KIND, $reference, Signer::account($user->id)) !== null;

        return Inertia::render('telework/certificate', [
            ...$certificate,
            'printUrl' => route('tenant.telework.certificate.print', [$tenant, $certificate['workCenter']['id']]),
            'signUrl' => $asked ? route('tenant.signatures.show', ['tenant' => $tenant, 'kind' => CertificateSignableSource::KIND, 'reference' => $reference]) : null,
        ]);
    }

    public function print(mixed $tenant, string $workCenter, WorkCenters $workCenters, VisibleCenters $visible, SignatureRecords $records, RecordAudit $audit, PrintedDocument $document, #[CurrentUser] User $user): View
    {
        $certificate = $this->certificate($tenant, $workCenter, $workCenters, $visible, $records, $user);
        $record = ['work_center_id' => $certificate['workCenter']['id']];
        $entry = $audit->handle('telework.certificate_printed', null, $record);
        Log::info('telework.certificate_printed', $record);

        return view('telework.certificate-print', [
            ...$certificate,
            'statement' => CertificateSignableSource::STATEMENT,
            // It names who declared, never who printed it: the audit entry behind the folio says that.
            'sheet' => $document->sheet('N037', $entry, $certificate['workCenter']['name'], null),
        ]);
    }

    /**
     * @return array{profileId: string, workCenter: array{id: string, name: string, legalName: string, rfc: string, address: string}, declaredOn: string, declaredBy: string|null, acta: array{folio: string, levelLabel: string, signedAt: string, actaUrl: string}|null}
     */
    private function certificate(mixed $tenant, string $workCenter, WorkCenters $workCenters, VisibleCenters $visible, SignatureRecords $records, User $user): array
    {
        Gate::authorize('view-telework');
        $center = Str::isUuid($workCenter) ? $workCenters->findActive($workCenter) : null;
        $limit = $visible->limitedTo($user->id);
        abort_if($center === null || ($limit !== null && ! in_array($center->id, $limit, true)), 404);
        $declared = TeleworkProfile::query()->where('work_center_id', $center->id)->where('has_teleworkers', false)->first(['id', 'declared_by', 'declared_on', 'certificate_signature_id']);
        $registered = Teleworker::query()->where('work_center_id', $center->id)->whereIn('status', [TeleworkerStatus::Active, TeleworkerStatus::Aspirant])->exists();
        $profile = $workCenters->profile($center->id);
        abort_if($declared === null || $registered || $profile === null, 404);
        $acta = $declared->certificate_signature_id === null ? null : ($records->summaries([$declared->certificate_signature_id])[$declared->certificate_signature_id] ?? null);

        return [
            'profileId' => $declared->id,
            'workCenter' => ['id' => $profile->id, 'name' => $profile->name, 'legalName' => $profile->legalName, 'rfc' => $profile->rfc, 'address' => $profile->address],
            'declaredOn' => $declared->declared_on->isoFormat('D [de] MMMM [de] YYYY'),
            'declaredBy' => User::query()->find($declared->declared_by, ['id', 'name'])?->name,
            // The level and the folio of its acta, never its text nor its stroke.
            'acta' => $acta === null ? null : ['folio' => $acta->folio, 'levelLabel' => $acta->levelLabel, 'signedAt' => $acta->signedAt, 'actaUrl' => route('tenant.signatures.print', [$tenant, $acta->id])],
        ];
    }
}
