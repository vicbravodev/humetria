<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Support\Readers;

use App\Modules\Assistant\Contracts\ComplianceReader;
use App\Modules\Assistant\Data\AssistantScope;
use App\Modules\Assistant\Data\ComplianceStatus;
use App\Modules\Assistant\Support\PanelLinks;
use App\Modules\Surveys\Contracts\SurveysStanding;
use App\Modules\Surveys\Data\SurveysSummary;

/**
 * Encuestas: the applications open, until when and how many answered, and whether the last one closed reached the minimum, all
 * counted over the surveys the person asking may see. No obligation: a line that only informs unless something is open. Never
 * the name of a survey, a question, an answer nor a person.
 */
final readonly class SurveysReader implements ComplianceReader
{
    public function __construct(private SurveysStanding $surveys, private PanelLinks $links) {}

    public function status(AssistantScope $scope): ComplianceStatus
    {
        $summary = $this->surveys->for($scope->userId);
        $last = match ($summary->lastClosedReachedMinimum) {
            true => 'La última que cerró llegó al mínimo de respuestas: sus resultados están listos.',
            false => 'La última que cerró no llegó al mínimo de respuestas: sus resultados no se muestran.',
            null => null,
        };
        [$state, $stateLabel] = $summary->openApplications > 0 ? ['in_progress', 'En curso'] : ['not_applicable', 'Informativo'];

        // ponytail: the panel has no surveys page yet; the line links to the dashboard until the list of surveys exists.
        return new ComplianceStatus('custom_surveys', 'Encuestas', $state, $stateLabel, implode(' ', array_filter([$this->open($summary), $last])), $this->links->dashboard());
    }

    private function open(SurveysSummary $summary): string
    {
        if ($summary->openApplications === 0) {
            return 'No tienes aplicaciones de encuestas abiertas.';
        }

        $open = trans_choice('{1} Tienes :count aplicación abierta|[2,*] Tienes :count aplicaciones abiertas', $summary->openApplications);
        $closes = $summary->nextClosesOn === null ? '' : ', la próxima cierra el '.$summary->nextClosesOn->isoFormat('D [de] MMMM');
        $answered = trans_choice('{1} ha contestado|[0,*] han contestado', $summary->answered);
        $people = $summary->invited > 0
            ? "{$summary->answered} de {$summary->invited} personas invitadas"
            : trans_choice('{1} :count persona|[0,*] :count personas', $summary->answered);

        return "{$open}{$closes}: {$answered} {$people}.";
    }
}
