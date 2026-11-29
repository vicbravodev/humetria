<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Support\Readers;

use App\Modules\Assistant\Contracts\ComplianceReader;
use App\Modules\Assistant\Data\AssistantScope;
use App\Modules\Assistant\Data\ComplianceStatus;
use App\Modules\Assistant\Support\PanelLinks;
use App\Modules\Recruitment\Contracts\RecruitmentStanding;
use App\Modules\Recruitment\Data\RecruitmentStandingData;

/**
 * Reclutamiento by its counts: open vacancies and their active applications by stage, requisitions waiting, offers sent,
 * ARCO requests due soon, the hires of the month, the median time to fill of the last 12 months and how many candidates the
 * retention erases this month. Pending while a requisition or an ARCO request waits for RH, in progress with open vacancies.
 * Never a candidate, a vacancy nor a CV.
 */
final readonly class RecruitmentReader implements ComplianceReader
{
    /** How each type of stage is told («3 en entrevista»), by the values of the standing (the enum is internal to Recruitment). */
    private const array STAGES = ['applied' => 'postulación', 'screening' => 'filtro', 'interview' => 'entrevista', 'assessment' => 'evaluación', 'offer' => 'oferta', 'hired' => 'contratación'];

    public function __construct(private RecruitmentStanding $recruitment, private PanelLinks $links) {}

    public function status(AssistantScope $scope): ComplianceStatus
    {
        $standing = $this->recruitment->current();
        $summary = implode(' ', array_filter([$this->vacancies($standing), ...$this->pending($standing)]));
        $link = $this->links->recruitment();

        return match (true) {
            $standing->pendingRequisitions > 0 || $standing->dataRequestsDueSoon > 0 => new ComplianceStatus('recruitment', 'Reclutamiento', 'pending', 'Pendiente', $summary, $link),
            $standing->openVacancies > 0 => new ComplianceStatus('recruitment', 'Reclutamiento', 'in_progress', 'En curso', $summary, $link),
            default => new ComplianceStatus('recruitment', 'Reclutamiento', 'not_applicable', 'Sin vacantes abiertas', $summary, $link),
        };
    }

    private function vacancies(RecruitmentStandingData $standing): string
    {
        if ($standing->openVacancies === 0) {
            return 'No tienes vacantes abiertas.';
        }

        $active = array_sum($standing->applicationsByStage);
        $vacancies = 'Tienes '.trans_choice('{1} :count vacante abierta|[2,*] :count vacantes abiertas', $standing->openVacancies);

        if ($active === 0) {
            return "{$vacancies}, aún sin postulaciones activas.";
        }

        $stages = [];

        foreach ($standing->applicationsByStage as $type => $count) {
            if ($count > 0) {
                $stages[] = "{$count} en ".(self::STAGES[$type] ?? $type);
            }
        }

        return "{$vacancies} con ".trans_choice('{1} :count postulación activa|[2,*] :count postulaciones activas', $active).': '.implode(', ', $stages).'.';
    }

    /** @return list<string> */
    private function pending(RecruitmentStandingData $standing): array
    {
        return array_values(array_filter([
            $standing->pendingRequisitions > 0 ? trans_choice('{1} :count requisición por aprobar.|[2,*] :count requisiciones por aprobar.', $standing->pendingRequisitions) : '',
            $standing->offersPendingApproval > 0 ? trans_choice('{1} :count oferta por aprobar.|[2,*] :count ofertas por aprobar.', $standing->offersPendingApproval) : '',
            $standing->offersAwaitingAnswer > 0 ? trans_choice('{1} :count oferta por responder.|[2,*] :count ofertas por responder.', $standing->offersAwaitingAnswer) : '',
            $standing->dataRequestsDueSoon > 0 ? trans_choice('{1} :count solicitud de derechos ARCO vence en 5 días o menos.|[2,*] :count solicitudes de derechos ARCO vencen en 5 días o menos.', $standing->dataRequestsDueSoon) : '',
            $standing->interviewsUpcoming > 0 ? trans_choice('{1} :count entrevista por venir.|[2,*] :count entrevistas por venir.', $standing->interviewsUpcoming) : '',
            $standing->scorecardsPending > 0 ? trans_choice('{1} :count evaluación de entrevista por enviar.|[2,*] :count evaluaciones de entrevista por enviar.', $standing->scorecardsPending) : '',
            $standing->hiresThisMonth > 0 ? trans_choice('{1} :count contratación este mes.|[2,*] :count contrataciones este mes.', $standing->hiresThisMonth) : '',
            $standing->candidatesErasedThisMonth > 0 ? trans_choice('{1} :count candidato se borra este mes al terminar su plazo de retención.|[2,*] :count candidatos se borran este mes al terminar su plazo de retención.', $standing->candidatesErasedThisMonth) : '',
            $standing->timeToFillDays === null ? '' : 'Tiempo para cubrir una plaza: '.trans_choice('{1} :count día|[0,*] :count días', (int) round($standing->timeToFillDays)).' (mediana de los últimos 12 meses).',
        ]));
    }
}
