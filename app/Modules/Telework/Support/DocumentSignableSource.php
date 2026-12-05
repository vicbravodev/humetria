<?php

declare(strict_types=1);

namespace App\Modules\Telework\Support;

use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Telework\Actions\Acknowledge;
use App\Modules\Telework\Models\Acknowledgement;
use App\Modules\Telework\Models\TeleworkDocument;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * The acknowledgement of a NOM-037 document version (criterios C-20 y C-23) as a document to sign (spec «Firma por documento»
 * §7): the version (its id is the reference) asked of a person or of a Comisión member, while it is in force in its center,
 * they are still expected to confirm it and the company uses NOM-037. A PDF is signed by the SHA-256 of its bytes (a version's
 * file is never replaced nor deleted); a text written with questions, by its sections. A person signs with a stroke, from the
 * phone or at the center's tablet; a member in the panel with the account's key, never at the tablet.
 */
final readonly class DocumentSignableSource implements SignableSource
{
    public const string KIND = 'telework.document';

    public function __construct(
        private AckAudience $audience,
        private VisibleCenters $visible,
        private FileStore $files,
        private WritingPage $writing,
        private Companies $companies,
        private Acknowledge $acknowledge,
    ) {}

    public function kinds(): array
    {
        return [self::KIND];
    }

    public function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument
    {
        // An id of another shape is no version (and never reaches a uuid column); the acknowledgement takes no answer.
        if ($kind !== self::KIND || $answer !== [] || preg_match(Signer::UUID, $reference) !== 1) {
            return null;
        }

        $version = TeleworkDocument::query()->inForce()->find($reference);

        return $version === null ? null : $this->document($version, $signer);
    }

    public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool
    {
        // Confirmed or superseded in between: the acta is not kept.
        try {
            if ($signer->userId !== null) {
                $this->acknowledge->inPanel($signer->userId, $document->reference, null, $signatureId);
            } elseif ($signer->employeeId !== null) {
                $this->acknowledge->byEmployee($signer->employeeId, $document->reference, null, $signatureId);
            }
        } catch (ValidationException|ModelNotFoundException) {
            return false;
        }

        return true;
    }

    public function pendingFor(Signer $signer): array
    {
        $asked = Acknowledgement::query()->whereNull('acknowledged_at')
            ->where($signer->userId === null ? 'employee_id' : 'user_id', $signer->userId ?? $signer->employeeId)->select('document_id');
        $versions = TeleworkDocument::query()->inForce()->whereIn('id', $asked)->orderBy('created_at')->orderBy('id')->get()->all();

        return array_values(array_filter(array_map(fn (TeleworkDocument $version): ?SignableDocument => $this->document($version, $signer), $versions)));
    }

    public function pendingCount(): int
    {
        if ($this->companies->current()->stopped('nom037')) {
            return 0;
        }

        // Only the requests that still count: those of whom each version in force expects today.
        // ponytail: one count query per version in force (at most one per kind and center), never per person; fold them into a
        // single grouped query if a company ever keeps hundreds of centers with telework.
        $versions = TeleworkDocument::query()->inForce()->get();
        $audiences = $this->audience->ofMany(array_values($versions->all()));

        return $versions->sum(fn (TeleworkDocument $version): int => $this->audience->requests($version, $audiences[$version->id])->whereNull('acknowledged_at')->count());
    }

    public function ability(): string
    {
        return 'view-telework';
    }

    /** Someone else's acta, to an account that may see the version's center, as the list of confirmations answers. */
    public function mayPrint(string $kind, string $reference, int $userId): bool
    {
        $center = $kind === self::KIND && preg_match(Signer::UUID, $reference) === 1 ? TeleworkDocument::query()->whereKey($reference)->value('work_center_id') : null;

        return is_string($center) && $this->visible->sees($userId, $center);
    }

    /** The version as `$signer` signs it, while they are still expected to confirm it and have not, in a company with NOM-037. */
    private function document(TeleworkDocument $version, Signer $signer): ?SignableDocument
    {
        $company = $this->companies->current();
        $audience = $this->audience->of($version);
        $expected = $signer->userId === null
            ? in_array($signer->employeeId, $audience->employeeIds, true)
            : in_array($signer->userId, $audience->userIds, true) && $this->visible->sees($signer->userId, $version->work_center_id);
        $open = $expected && Acknowledgement::query()->where('document_id', $version->id)->whereNull('acknowledged_at')
            ->where($signer->userId === null ? 'employee_id' : 'user_id', $signer->userId ?? $signer->employeeId)->exists();
        $hash = $version->path === null ? null : $this->files->sha256($version->path);

        // A PDF whose file cannot be read is not handed out: there would be nothing to sign.
        if (! $open || $company->stopped('nom037') || ($version->path !== null && $hash === null)) {
            return null;
        }

        $title = "{$version->kind->label()} · versión {$version->version}";
        $text = $version->path === null ? $this->written($version) : "Documento: {$version->kind->label()}, versión {$version->version}, archivo ".basename($version->path).", huella {$hash}";
        $person = $signer->userId === null;
        $page = $person ? route('portal.telework.show', $company->slug) : route('tenant.telework.documents.acknowledgements.index', [$company->slug, $version->id]);

        return new SignableDocument(self::KIND, $version->id, $title, $text, $hash, true, $person, $person ? $page : null, $page);
    }

    /** A text written with questions as the person reads it: its title, whose it is, its version and its sections. */
    private function written(TeleworkDocument $version): string
    {
        $page = $this->writing->document($version);

        return implode("\n\n", [
            "{$page['title']}\n{$page['owner']} · versión {$page['version']}",
            ...array_map(fn (array $section): string => "{$section['heading']}\n{$section['text']}", $page['sections']),
        ]);
    }
}
