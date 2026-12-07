<?php

declare(strict_types=1);

namespace App\Modules\Seating\Support;

use App\Modules\Campaigns\Contracts\CenterSurveys;
use App\Modules\Instruments\Data\RiskLevel;
use App\Modules\Seating\Enums\AssessmentStatus;
use App\Modules\Seating\Enums\MeasureStatus;
use App\Modules\Seating\Enums\RowState;
use App\Modules\Seating\Models\InternalRegulation;
use App\Modules\Seating\Models\MedicalReferral;
use App\Modules\Seating\Models\PauseAgreement;
use App\Modules\Seating\Models\PositionAssignment;
use App\Modules\Seating\Models\PreventiveMeasure;
use App\Modules\Seating\Models\RiskAcknowledgment;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Seating\Models\Seat;
use App\Modules\Seating\Models\SeatingDocument;
use App\Modules\Seating\Models\SeatingProfile;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Signatures\Contracts\SignatureRecords;
use App\Modules\Telework\Contracts\Committee;
use App\Modules\Tenancy\Data\WorkCenterProfile;
use Illuminate\Support\Facades\Gate;

/**
 * What the printable dossier («expediente») of a work center sends to the browser: one section per requirement with what
 * exists, with its date, or «Falta»; the distribution of risk levels without names; the documents; and the links back into
 * the application. The dossier may leave the system on paper, so it carries dates, states and counts, and never the
 * assessments of a person, the photos, the referrals or the answers of the survey: those are only counted, with a link
 * (criteria C-17 and C-18). It is built whole, in a fixed number of queries whatever the positions, people and seats.
 */
final readonly class Dossier
{
    /** Without an acta: an assessment signed before there were actas (or by the demo), a confirmation without a signature. */
    private const array ORDER = ['Firmado con su llave', 'Firmado en la tableta', 'Firmada sin acta', 'Confirmación sin firma'];

    private const array UNSIGNED = ['assessments' => 'Firmada sin acta', 'acknowledgments' => 'Confirmación sin firma'];

    public function __construct(private CenterBoard $board, private Committee $committee, private CenterSurveys $surveys, private SignatureRecords $records) {}

    /**
     * @return array<string, mixed>
     */
    public function build(WorkCenterProfile $center, string $generatedBy, bool $readyOnly = false): array
    {
        $id = $center->id;
        $signed = RiskAssessment::query()->where('work_center_id', $id)->where('status', AssessmentStatus::Signed)->orderBy('signed_at')->orderBy('id')->get(['id', 'employee_id', 'level', 'signed_at', 'recorded_in_document_id', 'signature_id']);
        $positions = StandingPosition::query()->where('work_center_id', $id)->orderBy('name')->orderBy('id')->get(['id', 'name', 'placement', 'nature_allows', 'nature_reason']);
        $held = PositionAssignment::query()->whereIn('position_id', $positions->modelKeys())->whereNull('ends_on')->pluck('employee_id')->all();
        $current = $signed->filter(fn (RiskAssessment $assessment): bool => in_array($assessment->employee_id, $held, true))->keyBy('employee_id')->sortBy('signed_at')->values();
        $documents = SeatingDocument::query()->where('work_center_id', $id)->orderBy('document_on')->orderBy('id')->get(['kind', 'title', 'document_on', 'incisos']);
        $facts = new DossierFacts(
            SeatingProfile::query()->where('work_center_id', $id)->first(['sector', 'no_standing_positions', 'declared_on']),
            $positions,
            Seat::query()->where('work_center_id', $id)->orderBy('created_at')->orderBy('id')->get(['position_id', 'kind', 'use', 'quantity', 'condition', 'signposted', 'location', 'photo_path']),
            $signed,
            $current,
            PreventiveMeasure::query()->where('work_center_id', $id)->where('status', '!=', MeasureStatus::Cancelled)->orderBy('due_on')->orderBy('id')->get(['kind', 'status', 'due_on']),
            PauseAgreement::query()->where('work_center_id', $id)->orderBy('agreed_on')->orderBy('id')->get(['position_id', 'pauses_per_shift', 'minutes_each', 'agreed_on']),
            InternalRegulation::query()->where('work_center_id', $id)->first(['status', 'signed_on', 'deposited_on', 'deposit_folio', 'distributed_on']),
            $documents,
            count($this->committee->userIdsOf($id)),
        );
        $board = $this->board->for($id)['requirements'];

        return [
            'workCenterId' => $id,
            'header' => ['legalName' => $center->legalName, 'rfc' => $center->rfc, 'workCenter' => $center->name, 'address' => $center->address, 'generatedOn' => Today::date(), 'generatedBy' => $generatedBy],
            'rows' => array_map(fn (array $requirement): array => [
                'key' => $requirement['key'],
                'number' => $requirement['number'],
                'label' => $requirement['label'],
                'state' => $requirement['state'],
                'stateLabel' => $requirement['stateLabel'],
                'lines' => DossierLines::of($requirement['key'], $requirement['state'], $requirement['count'], $facts, $requirement['reason']),
            ], array_values(array_filter($board, fn (array $requirement): bool => ! $readyOnly || $requirement['state'] === RowState::Met->value))),
            'levels' => $this->levels($current->all()),
            'signatures' => $this->signatures($current->all()),
            'documents' => array_values($documents->map(fn (SeatingDocument $document): array => [
                'kindLabel' => $document->kind->label(),
                'title' => $document->title,
                'documentOn' => $document->document_on->toDateString(),
                'incisos' => $document->incisos,
            ])->all()),
            'links' => $this->links($id, $signed->count(), $facts->seats->filter(fn (Seat $seat): bool => $seat->photo_path !== null)->count()),
            'fineNote' => sprintf(
                'La LFT no fija una multa propia para esta obligación; las multas aplicables van de %s a %s UMA por persona afectada, y se duplican si reinciden. Este expediente cuenta lo registrado en Humetría: no afirma qué multa aplicaría la autoridad.',
                number_format(config()->integer('seating.fine_uma_min')),
                number_format(config()->integer('seating.fine_uma_max')),
            ),
        ];
    }

    /**
     * The current assessments, counted by level; no names.
     *
     * @param  array<int, RiskAssessment>  $current
     * @return array{low: int, medium: int, high: int}
     */
    private function levels(array $current): array
    {
        $count = fn (RiskLevel $level): int => count(array_filter($current, fn (RiskAssessment $assessment): bool => $assessment->level === $level));

        return ['low' => $count(RiskLevel::Low), 'medium' => $count(RiskLevel::Medium), 'high' => $count(RiskLevel::High)];
    }

    /**
     * How the current assessments and their acknowledgments were signed, counted by level (spec «Firma por documento» §9):
     * never who, nor an acta's text or stroke. Each acta is verified by its folio and QR, which is said only when there is one.
     *
     * @param  array<int, RiskAssessment>  $current
     * @return string|null the sentences, one after the other; null while nothing was signed
     */
    private function signatures(array $current): ?string
    {
        $ids = ['assessments' => array_map(fn (RiskAssessment $assessment): ?string => $assessment->signature_id, $current)];
        $ids['acknowledgments'] = RiskAcknowledgment::query()->whereIn('assessment_id', array_map(fn (RiskAssessment $assessment): string => $assessment->id, $current))->get(['signature_id'])->map(fn (RiskAcknowledgment $acknowledgment): ?string => $acknowledgment->signature_id)->all();
        $signed = array_values(array_filter([...$ids['assessments'], ...$ids['acknowledgments']], is_string(...)));
        $summaries = $signed === [] ? [] : $this->records->summaries($signed);
        $lines = [];

        foreach (['assessments' => 'Evaluaciones vigentes', 'acknowledgments' => 'Acuses de riesgos'] as $key => $title) {
            $counts = array_count_values(array_map(fn (?string $id): string => $id !== null && isset($summaries[$id]) ? $summaries[$id]->levelLabel : self::UNSIGNED[$key], $ids[$key]));
            // The strongest level first: the key, the tablet, then what has no acta.
            $parts = array_values(array_filter(array_map(fn (string $label): ?string => isset($counts[$label]) ? "{$label}: {$counts[$label]}" : null, self::ORDER)));
            $parts === [] || $lines[] = "{$title}: ".implode(' · ', $parts).'.';
        }

        $summaries === [] || $lines[] = 'Cada acta de firma se verifica con su folio y su código QR.';

        return $lines === [] ? null : implode(' ', $lines);
    }

    /**
     * What stays inside the application, with how many there are and whether the person can open it.
     *
     * @return list<array{key: string, label: string, count: int, open: bool}>
     */
    private function links(string $workCenterId, int $assessments, int $photos): array
    {
        $assess = Gate::allows('assess-seating');

        return [
            ['key' => 'people', 'label' => 'Evaluaciones por persona', 'count' => $assessments, 'open' => $assess],
            ['key' => 'inventory', 'label' => 'Fotos de los asientos', 'count' => $photos, 'open' => true],
            ['key' => 'people', 'label' => 'Canalizaciones', 'count' => MedicalReferral::query()->where('work_center_id', $workCenterId)->count(), 'open' => $assess],
            ['key' => 'survey', 'label' => 'Respuestas de la encuesta', 'count' => $this->surveys->forCenter($workCenterId)[0]->answered ?? 0, 'open' => Gate::allows('manage-seating')],
        ];
    }
}
