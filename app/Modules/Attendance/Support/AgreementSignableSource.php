<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Actions\AcceptAgreement;
use App\Modules\Attendance\Models\AttendanceAgreement;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;

/**
 * The agreement on the electronic record (criterio 5.1) as a document the person signs (spec «Firma por documento» §7): its
 * version is the reference, and its text is the agreement whole, which the acta freezes. A step of its own before the first
 * mark, once per version, with a stroke and the key (from Marcar or the portal) or the badge and PIN at the center's tablet;
 * never as a confirmation without a signature. Asked while the person has not accepted the current version, is active and
 * marks (the roster places them, as Marcar and the tablet read them), and the company uses Asistencia.
 */
final readonly class AgreementSignableSource implements SignableSource
{
    public const string KIND = 'attendance.agreement';

    /** What signing the agreement says, after its text. */
    private const string SIGNS = 'Firmo que leí este acuerdo y que lo acepto.';

    public function __construct(private CurrentAgreement $agreement, private AgreementStatus $status, private Roster $roster, private Companies $companies, private WorkCenters $workCenters, private AcceptAgreement $accept) {}

    public function kinds(): array
    {
        return [self::KIND];
    }

    public function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument
    {
        // Only the current version, written as it is (`3`, never `03`), and no answer: there is nothing to choose.
        if ($kind !== self::KIND || $answer !== [] || $signer->employeeId === null || $reference !== (string) $this->agreement->get()->version) {
            return null;
        }

        return $this->asked($signer->employeeId) ? $this->document() : null;
    }

    public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool
    {
        if ($document->kind !== self::KIND || $signer->employeeId === null) {
            return false;
        }

        // The person's lock, as their marks take it: two signatures begun at once leave one acceptance.
        MarkLock::of($signer->employeeId);
        $current = $this->document();

        // Accepted in between, or the text changed: the acta is not kept, as the agreement no longer reads as signed.
        if ($document->reference !== $current->reference || $document->text !== $current->text || ! $this->asked($signer->employeeId)) {
            return false;
        }

        $this->accept->handle($signer->employeeId, null, (int) $document->reference, signatureId: $signatureId);

        return true;
    }

    public function pendingFor(Signer $signer): array
    {
        return $signer->employeeId !== null && $this->asked($signer->employeeId) ? [$this->document()] : [];
    }

    /** The people still to sign the current version before they mark: the active people of the centers in use. */
    public function pendingCount(): int
    {
        if (! $this->companies->current()->allows('attendance')) {
            return 0;
        }

        $centers = array_values(array_map(fn (WorkCenterSummary $center): string => $center->id, array_filter($this->workCenters->all(), fn (WorkCenterSummary $center): bool => ! $center->archived)));
        $people = array_values(array_unique(array_merge([], ...array_values($centers === [] ? [] : $this->roster->activeIdsInMany($centers)))));

        // Nobody to ask: no count, and no first version written just to count.
        return $people === [] ? 0 : count($people) - count($this->status->acceptedAmong($people));
    }

    public function ability(): string
    {
        return 'view-attendance';
    }

    /**
     * Someone else's acta of the agreement, to whoever reads the registro: its pages show every person of the company, with no
     * restriction by center, so it is enough that the version is one of the company's.
     */
    public function mayPrint(string $kind, string $reference, int $userId): bool
    {
        return $kind === self::KIND && preg_match('/\A[1-9]\d{0,4}\z/', $reference) === 1 && AttendanceAgreement::query()->where('version', (int) $reference)->exists();
    }

    /** Whether the agreement waits for the person: the company uses Asistencia, the roster places them active, and they have not accepted the current version. */
    private function asked(string $employeeId): bool
    {
        return $this->companies->current()->allows('attendance') && $this->roster->find($employeeId)?->active === true && ! $this->status->accepted($employeeId);
    }

    /** The agreement as the person reads and signs it, in Marcar, at the tablet and in the acta alike: its body, and what signing says. */
    public static function text(string $body): string
    {
        return $body."\n\n".self::SIGNS;
    }

    /** The current version as a document: the agreement whole, and what signing it says. */
    private function document(): SignableDocument
    {
        $current = $this->agreement->get();
        $marcar = route('attendance.device.punch.show', $this->companies->current()->slug);

        return new SignableDocument(
            self::KIND,
            (string) $current->version,
            "Acuerdo de registro de jornada, versión {$current->version}",
            self::text($current->body),
            null,
            true,
            true,
            null,
            $marcar,
        );
    }
}
