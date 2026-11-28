<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Support\Readers;

use App\Modules\Assistant\Contracts\ComplianceReader;
use App\Modules\Assistant\Data\AssistantScope;
use App\Modules\Assistant\Data\ComplianceStatus;
use App\Modules\Assistant\Support\PanelLinks;
use App\Modules\Onboarding\Contracts\OnboardingStanding;

/**
 * Ingreso by its counts: the onboardings in progress, those whose person still owes a required document and those with a
 * document waiting for RH. Pending while a document waits for review, in progress while a file is open. Never a person
 * nor a document.
 */
final readonly class OnboardingReader implements ComplianceReader
{
    public function __construct(private OnboardingStanding $onboarding, private PanelLinks $links) {}

    public function status(AssistantScope $scope): ComplianceStatus
    {
        $standing = $this->onboarding->current();
        $summary = implode(' ', array_filter([
            $standing->open === 0 ? 'No tienes ingresos en curso.' : 'Tienes '.trans_choice('{1} :count ingreso en curso.|[2,*] :count ingresos en curso.', $standing->open),
            $standing->withPendingDocuments > 0 ? trans_choice('{1} :count ingreso con documentos pendientes.|[2,*] :count ingresos con documentos pendientes.', $standing->withPendingDocuments) : '',
            $standing->inReview > 0 ? trans_choice('{1} :count ingreso con documentos por revisar.|[2,*] :count ingresos con documentos por revisar.', $standing->inReview) : '',
        ]));
        // ponytail: the panel until Ingreso has its own screen; then PanelLinks::onboarding().
        $link = $this->links->dashboard();

        return match (true) {
            $standing->inReview > 0 => new ComplianceStatus('onboarding', 'Ingresos', 'pending', 'Pendiente', $summary, $link),
            $standing->open > 0 => new ComplianceStatus('onboarding', 'Ingresos', 'in_progress', 'En curso', $summary, $link),
            default => new ComplianceStatus('onboarding', 'Ingresos', 'not_applicable', 'Sin ingresos en curso', $summary, $link),
        };
    }
}
