<?php

declare(strict_types=1);

namespace App\Modules\Seating\Support;

use App\Modules\Seating\Models\SeatingProfile;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Support\Facades\Log;

/**
 * The certificate that Ley Silla does not apply to a work center (rediseño v2, decisiones A2 y D6) as a document whoever
 * declared it signs (spec «Firma por documento» §7): in the panel, with a stroke and the account's key, never at the tablet.
 * The declaration takes effect as before; signing is a step apart, while nobody works standing there, no position was
 * registered since and it is unsigned. Declaring again leaves it unsigned. The profile's id is the reference.
 */
final readonly class CertificateSignableSource implements SignableSource
{
    public const string KIND = 'seating.certificate';

    /** What the certificate declares, the same on screen, printed and in the acta. */
    public const string STATEMENT = 'Se declaró que en este centro de trabajo nadie hace su trabajo de pie durante su jornada laboral. Por eso no tiene puestos que requieran los asientos que pide el artículo 132, fracción V, de la Ley Federal del Trabajo mientras eso no cambie.';

    public function __construct(private CenterAccess $centers, private Companies $companies, private WorkCenters $workCenters, private Members $members) {}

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

        $profile = SeatingProfile::query()->find($reference);

        return $profile === null ? null : $this->document($profile, $signer->userId);
    }

    public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool
    {
        // Declared again, by someone else or with people standing, or signed in between: the acta is not kept.
        $profile = SeatingProfile::query()->whereKey($document->reference)->where('declared_by', $signer->userId)->where('no_standing_positions', true)->whereNull('certificate_signature_id')->lockForUpdate()->first();

        if ($profile === null) {
            return false;
        }

        $profile->forceFill(['certificate_signature_id' => $signatureId])->save();
        Log::info('seating.certificate_signed', ['work_center_id' => $profile->work_center_id, 'signature_id' => $signatureId]);

        return true;
    }

    public function pendingFor(Signer $signer): array
    {
        $userId = $signer->userId;
        $profiles = $userId === null ? [] : SeatingProfile::query()->where('declared_by', $userId)->where('no_standing_positions', true)->whereNull('certificate_signature_id')->orderBy('id')->get()->all();

        return array_values(array_filter(array_map(fn (SeatingProfile $profile): ?SignableDocument => $userId === null ? null : $this->document($profile, $userId), $profiles)));
    }

    public function pendingCount(): int
    {
        if ($this->companies->current()->stopped('seating')) {
            return 0;
        }

        return SeatingProfile::query()->where('no_standing_positions', true)->whereNull('certificate_signature_id')
            ->whereNotIn('work_center_id', StandingPosition::query()->select('work_center_id'))->count();
    }

    public function ability(): string
    {
        return 'view-seating';
    }

    /** Someone else's acta, to an account that may see its center in Ley Silla, as the center's pages answer. */
    public function mayPrint(string $kind, string $reference, int $userId): bool
    {
        $center = $kind === self::KIND && preg_match(Signer::UUID, $reference) === 1 ? SeatingProfile::query()->whereKey($reference)->value('work_center_id') : null;

        return is_string($center) && $this->centers->visibleTo($userId, $center) !== null;
    }

    /** The certificate of `$profile` as a document, while `$userId` declared it, it applies and it is unsigned. */
    private function document(SeatingProfile $profile, int $userId): ?SignableDocument
    {
        $company = $this->companies->current();
        $center = $this->workCenters->profile($profile->work_center_id);
        $unsigned = $profile->declared_by === $userId && $profile->no_standing_positions && $profile->certificate_signature_id === null;

        if (! $unsigned || $center === null || $company->stopped('seating') || StandingPosition::query()->where('work_center_id', $center->id)->exists()) {
            return null;
        }

        $text = implode("\n", [
            'Constancia de que la norma no aplica: Ley Silla · trabajo de pie',
            "Empresa: {$center->legalName} · RFC {$center->rfc}",
            "Centro de trabajo: {$center->name} · {$center->address}",
            'Declarado el '.$profile->declared_on->isoFormat('D [de] MMMM [de] YYYY'),
            'Declaró: '.($this->members->find($userId)->name ?? ''),
            '',
            self::STATEMENT,
        ]);
        $page = route('tenant.seating.certificate', [$company->slug, $center->id]);

        return new SignableDocument(self::KIND, $profile->id, "Constancia de que Ley Silla no aplica · {$center->name}", $text, null, true, false, null, $page);
    }
}
