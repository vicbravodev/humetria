<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Support\Readers;

use App\Modules\Assistant\Contracts\ComplianceReader;
use App\Modules\Assistant\Contracts\ToldWhereItApplies;
use App\Modules\Assistant\Data\AssistantScope;
use App\Modules\Assistant\Data\ComplianceStatus;
use App\Modules\Assistant\Support\PanelLinks;
use App\Modules\Organization\Contracts\SignupInbox;

/**
 * Solicitudes de alta by their counts: pending while requests by link wait for review, up to date while links take requests
 * and nothing waits. Told only then, to whoever manages the organization; never who asked.
 */
final readonly class SignupReader implements ComplianceReader, ToldWhereItApplies
{
    public function __construct(private SignupInbox $inbox, private PanelLinks $links) {}

    public function appliesTo(AssistantScope $scope): bool
    {
        return $this->inbox->waiting() > 0 || $this->inbox->openLinks() > 0;
    }

    public function status(AssistantScope $scope): ComplianceStatus
    {
        $waiting = $this->inbox->waiting();
        $open = $this->inbox->openLinks();
        $links = $open === 0 ? 'Ningún enlace recibe registros ahora.' : trans_choice('{1} :count enlace recibe registros.|[2,*] :count enlaces reciben registros.', $open);

        return $waiting > 0
            ? new ComplianceStatus('signup_requests', 'Solicitudes de alta', 'pending', 'Pendiente', trans_choice('{1} Tienes :count solicitud de alta por revisar.|[2,*] Tienes :count solicitudes de alta por revisar.', $waiting).' '.$links, $this->links->signupRequests())
            : new ComplianceStatus('signup_requests', 'Solicitudes de alta', 'up_to_date', 'Al día', 'No hay solicitudes de alta por revisar. '.$links, $this->links->signupLinks());
    }
}
