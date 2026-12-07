<?php

declare(strict_types=1);

namespace App\Modules\Seating\Support;

use App\Modules\Seating\Actions\SignAssessment;
use App\Modules\Seating\Enums\AssessmentStatus;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Telework\Contracts\Committee;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * The risk assessment as a document the Comisión signs (criterio C-07; spec «Firma por documento» §7): a draft of a center
 * where the account sits on the Comisión, ready to sign, with the company using Ley Silla. It is signed in the panel with a
 * stroke and the account's key, never at the tablet; without the key the assessment is not signed. Its id is the reference.
 */
final readonly class AssessmentSignableSource implements SignableSource
{
    public const string KIND = 'seating.assessment';

    public function __construct(private CenterAccess $centers, private Committee $committee, private AssessmentSnapshot $snapshot, private AssessmentText $text, private Companies $companies, private SignAssessment $sign) {}

    public function kinds(): array
    {
        return [self::KIND];
    }

    public function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument
    {
        // An id of another shape is no assessment (and never reaches a uuid column); the assessment takes no answer.
        if ($kind !== self::KIND || $answer !== [] || $signer->userId === null || preg_match(Signer::UUID, $reference) !== 1) {
            return null;
        }

        $draft = RiskAssessment::query()->whereKey($reference)->where('status', AssessmentStatus::Draft)->first();

        return $draft === null ? null : $this->document($draft, $signer->userId);
    }

    public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool
    {
        $assessment = RiskAssessment::query()->find($document->reference);

        if ($assessment === null || $signer->userId === null) {
            return false;
        }

        // Signed in between (by another member, or no longer complete): the acta is not kept.
        try {
            return $this->sign->handle($assessment, $signer->userId, $signatureId, $document->text)->signature_id === $signatureId;
        } catch (ValidationException|AuthorizationException) {
            return false;
        }
    }

    public function pendingFor(Signer $signer): array
    {
        $userId = $signer->userId;

        if ($userId === null) {
            return [];
        }

        $drafts = RiskAssessment::query()->whereIn('work_center_id', $this->committee->workCenterIds($userId))->where('status', AssessmentStatus::Draft)->orderBy('created_at')->orderBy('id')->get();

        return array_values(array_filter($drafts->map(fn (RiskAssessment $draft): ?SignableDocument => $this->document($draft, $userId))->all()));
    }

    /** The drafts that can be signed now: one still missing a datum, or whose person left the position, waits for the Comisión, not for a signature. */
    public function pendingCount(): int
    {
        if ($this->companies->current()->stopped('seating')) {
            return 0;
        }

        // ponytail: ready() reads the position, center and person of each draft (about five queries a draft); drafts are the
        // Comisión's open work, dozens at most. Batch the readiness check if a company ever keeps hundreds of drafts.
        return RiskAssessment::query()->where('status', AssessmentStatus::Draft)->get()->filter(function (RiskAssessment $draft): bool {
            try {
                $this->snapshot->ready($draft, null);

                return true;
            } catch (ValidationException) {
                return false;
            }
        })->count();
    }

    public function ability(): string
    {
        return 'assess-seating';
    }

    /** Someone else's acta, to an account that may see its center in Ley Silla, as the center's pages answer. */
    public function mayPrint(string $kind, string $reference, int $userId): bool
    {
        $center = $kind === self::KIND && preg_match(Signer::UUID, $reference) === 1 ? RiskAssessment::query()->whereKey($reference)->value('work_center_id') : null;

        return is_string($center) && $this->centers->visibleTo($userId, $center) !== null;
    }

    /** The draft as a document, while the account sits on its center's Comisión and it can be signed now. */
    private function document(RiskAssessment $draft, int $userId): ?SignableDocument
    {
        $company = $this->companies->current();

        if ($company->stopped('seating') || ! $this->committee->isMember($userId, $draft->work_center_id)) {
            return null;
        }

        try {
            [$facts, $score] = $this->snapshot->ready($draft, $userId);
        } catch (ValidationException) {
            return null;
        }

        $page = route('tenant.seating.assessments.show', [$company->slug, $draft->id]);
        // Its title names the position, never the person: the person is in the text, which only who may read it sees.
        $title = 'Evaluación de riesgo por trabajo de pie · '.(is_string($facts['position_name']) ? $facts['position_name'] : '');

        return new SignableDocument(self::KIND, $draft->id, $title, $this->text->of($draft, $facts, $score->total, $score->level->label()), null, true, false, null, $page);
    }
}
