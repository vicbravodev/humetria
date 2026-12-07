<?php

declare(strict_types=1);

namespace App\Modules\Telework\Support;

use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Telework\Enums\TeleworkerStatus;
use App\Modules\Telework\Models\Teleworker;
use App\Modules\Telework\Models\TeleworkProfile;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Support\Facades\Log;

/**
 * The certificate that NOM-037 does not apply to a work center (rediseño v2, decisiones A2 y D6) as a document whoever
 * declared it signs (spec «Firma por documento» §7): in the panel, with a stroke and the account's key, never at the tablet.
 * The declaration takes effect as before; signing is a step apart, while nobody works away more than 40 % of their time
 * there, nobody was registered since and it is unsigned. Declaring again leaves it unsigned. The profile's id is the reference.
 */
final readonly class CertificateSignableSource implements SignableSource
{
    public const string KIND = 'telework.certificate';

    /** What the certificate declares, the same on screen, printed and in the acta. */
    public const string STATEMENT = 'Se declaró que en este centro de trabajo nadie labora fuera de sus instalaciones más del 40 % de su tiempo. Por eso no tiene personas en teletrabajo en los términos del artículo 330-A de la Ley Federal del Trabajo, y la NOM-037-STPS-2023 no le aplica mientras eso no cambie.';

    public function __construct(private VisibleCenters $visible, private Companies $companies, private WorkCenters $workCenters, private Members $members) {}

    public function kinds(): array
    {
        return [self::KIND];
    }

    public function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument
    {
        // An id of another shape is no profile (and never reaches a uuid column); the certificate takes no answer.
        if ($kind !== self::KIND || $answer !== [] || $signer->userId === null || preg_match(Signer::UUID, $reference) !== 1) {
            return null;
        }

        $profile = TeleworkProfile::query()->find($reference);

        return $profile === null ? null : $this->document($profile, $signer->userId);
    }

    public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool
    {
        // Declared again, by someone else or with people teleworking, or signed in between: the acta is not kept.
        $profile = TeleworkProfile::query()->whereKey($document->reference)->where('declared_by', $signer->userId)->where('has_teleworkers', false)->whereNull('certificate_signature_id')->lockForUpdate()->first();

        if ($profile === null) {
            return false;
        }

        $profile->forceFill(['certificate_signature_id' => $signatureId])->save();
        Log::info('telework.certificate_signed', ['work_center_id' => $profile->work_center_id, 'signature_id' => $signatureId]);

        return true;
    }

    public function pendingFor(Signer $signer): array
    {
        $userId = $signer->userId;
        $profiles = $userId === null ? [] : TeleworkProfile::query()->where('declared_by', $userId)->where('has_teleworkers', false)->whereNull('certificate_signature_id')->orderBy('id')->get()->all();

        return array_values(array_filter(array_map(fn (TeleworkProfile $profile): ?SignableDocument => $userId === null ? null : $this->document($profile, $userId), $profiles)));
    }

    public function pendingCount(): int
    {
        if ($this->companies->current()->stopped('nom037')) {
            return 0;
        }

        return TeleworkProfile::query()->where('has_teleworkers', false)->whereNull('certificate_signature_id')
            ->whereNotIn('work_center_id', Teleworker::query()->whereIn('status', [TeleworkerStatus::Active, TeleworkerStatus::Aspirant])->select('work_center_id'))->count();
    }

    public function ability(): string
    {
        return 'view-telework';
    }

    /** Someone else's acta, to an account that may see its center in NOM-037, as the certificate's page answers. */
    public function mayPrint(string $kind, string $reference, int $userId): bool
    {
        $center = $kind === self::KIND && preg_match(Signer::UUID, $reference) === 1 ? TeleworkProfile::query()->whereKey($reference)->value('work_center_id') : null;

        return is_string($center) && $this->visible->sees($userId, $center);
    }

    /** The certificate of `$profile` as a document, while `$userId` declared it, it applies, it is unsigned and they see its center. */
    private function document(TeleworkProfile $profile, int $userId): ?SignableDocument
    {
        $company = $this->companies->current();
        $center = $this->workCenters->profile($profile->work_center_id);
        $unsigned = $profile->declared_by === $userId && ! $profile->has_teleworkers && $profile->certificate_signature_id === null;
        $registered = Teleworker::query()->where('work_center_id', $profile->work_center_id)->whereIn('status', [TeleworkerStatus::Active, TeleworkerStatus::Aspirant])->exists();

        if (! $unsigned || $center === null || $company->stopped('nom037') || $registered || ! $this->visible->sees($userId, $center->id)) {
            return null;
        }

        $text = implode("\n", [
            'Constancia de que la norma no aplica: NOM-037-STPS-2023 · Teletrabajo',
            "Empresa: {$center->legalName} · RFC {$center->rfc}",
            "Centro de trabajo: {$center->name} · {$center->address}",
            'Declarado el '.$profile->declared_on->isoFormat('D [de] MMMM [de] YYYY'),
            'Declaró: '.($this->members->find($userId)->name ?? ''),
            '',
            self::STATEMENT,
        ]);
        $page = route('tenant.telework.certificate', [$company->slug, $center->id]);

        return new SignableDocument(self::KIND, $profile->id, "Constancia de que NOM-037 no aplica · {$center->name}", $text, null, true, false, null, $page);
    }
}
