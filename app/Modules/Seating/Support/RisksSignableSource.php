<?php

declare(strict_types=1);

namespace App\Modules\Seating\Support;

use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Organization\Data\NewcomerEntry;
use App\Modules\Seating\Actions\AcknowledgeRisks;
use App\Modules\Seating\Enums\AssessmentStatus;
use App\Modules\Seating\Models\RiskAcknowledgment;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Signatures\Contracts\ReadBehindProof;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * The acknowledgment of the risks (criterio C-11, Quinta H) as a document the person signs (spec «Firma por documento» §7):
 * the result of their current signed assessment (its id is the reference) and its measures, while they have not
 * acknowledged it, are active and the company uses Ley Silla. It is signed with a stroke, from the phone or at the center's
 * tablet. Only a new signed assessment asks again: a change of measures does not.
 */
final readonly class RisksSignableSource implements ReadBehindProof, SignableSource
{
    public const string KIND = 'seating.risks';

    public function __construct(private CenterAccess $centers, private Newcomers $people, private Companies $companies, private AcknowledgeRisks $acknowledge) {}

    public function kinds(): array
    {
        return [self::KIND];
    }

    public function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument
    {
        // An id of another shape is no assessment (and never reaches a uuid column); the acknowledgment takes no answer.
        if ($kind !== self::KIND || $answer !== [] || $signer->employeeId === null || preg_match(Signer::UUID, $reference) !== 1) {
            return null;
        }

        $document = $this->document($signer->employeeId);

        return $document?->reference === $reference ? $document : null;
    }

    public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool
    {
        if ($signer->employeeId === null) {
            return false;
        }

        try {
            $acknowledgment = $this->acknowledge->handle($signer->employeeId, $signatureId);
        } catch (ModelNotFoundException) {
            return false;
        }

        // Acknowledged in between, or another assessment signed since: the acta is not kept.
        return $acknowledgment->signature_id === $signatureId && $acknowledgment->assessment_id === $document->reference;
    }

    public function pendingFor(Signer $signer): array
    {
        $document = $signer->employeeId === null ? null : $this->document($signer->employeeId);

        return $document === null ? [] : [$document];
    }

    public function pendingCount(): int
    {
        if ($this->companies->current()->stopped('seating')) {
            return 0;
        }

        // The current (latest) signed assessment of each person, of those still active, that they have not acknowledged.
        $current = RiskAssessment::query()->where('status', AssessmentStatus::Signed)->orderBy('signed_at')->get(['id', 'employee_id'])->keyBy('employee_id');
        $active = array_filter($this->people->findMany(array_values($current->map(fn (RiskAssessment $assessment): string => $assessment->employee_id)->all())), fn (NewcomerEntry $person): bool => $person->active);
        $acknowledged = RiskAcknowledgment::query()->whereIn('assessment_id', $current->pluck('id'))->pluck('assessment_id')->all();

        return $current->filter(fn (RiskAssessment $assessment): bool => isset($active[$assessment->employee_id]) && ! in_array($assessment->id, $acknowledged, true))->count();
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

    /**
     * What the person is asked to acknowledge now, while they are active and the company uses Ley Silla. The person is read as
     * their own portal reads them: whoever's profile became incomplete after their assessment still acknowledges it.
     */
    private function document(string $employeeId): ?SignableDocument
    {
        $company = $this->companies->current();
        $pending = $company->stopped('seating') || $this->people->find($employeeId)?->active !== true ? null : (new PortalAssessment($employeeId))->toConfirm();

        if ($pending === null) {
            return null;
        }

        $page = route('portal.seating.acknowledgment', $company->slug);

        return new SignableDocument(self::KIND, $pending['assessmentId'], 'Acuse de riesgos de trabajo de pie (Ley Silla)', self::text($pending), null, true, true, $page, $page);
    }

    /**
     * The result as the person reads it, and what signing it says.
     *
     * @param  array{assessmentId: string, level: string|null, levelLabel: string|null, signedOn: string|null, measures: list<string>}  $pending
     */
    private static function text(array $pending): string
    {
        $measures = $pending['measures'] === [] ? ['Su empresa le dirá qué medidas toma para cuidarle.'] : array_map(fn (string $measure): string => "- {$measure}", $pending['measures']);
        $on = $pending['signedOn'] === null ? '' : ' el '.implode('/', array_reverse(explode('-', $pending['signedOn'])));

        return implode("\n\n", [
            "Resultado de su evaluación\nLa Comisión de Seguridad e Higiene evaluó su trabajo de pie{$on}.",
            'Su nivel de riesgo: '.($pending['levelLabel'] ?? '—'),
            implode("\n", ['Medidas para cuidarle', ...$measures]),
            'Firmo que me informaron de los riesgos de trabajar de pie y de las medidas de este resultado (Disposiciones de Ley Silla, Quinta H).',
        ]);
    }
}
