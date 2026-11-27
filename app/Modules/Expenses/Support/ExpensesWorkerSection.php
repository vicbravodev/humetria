<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerSection;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;

/**
 * «Mis gastos» in the person's start when their work center has Gastos on, with how many requests of their team wait for
 * them. A manager whose own center has it off still sees their team's, while any waits.
 */
final readonly class ExpensesWorkerSection implements WorkerSection
{
    public function __construct(private Companies $companies, private CenterAccess $access) {}

    public function for(WorkerIdentity $person): ?WorkerSectionLink
    {
        $slug = $this->companies->current()->slug;
        $waiting = PortalTeamPages::pendingFor($person->employeeId);

        if ($this->access->enabledFor($person->employeeId)) {
            return new WorkerSectionLink('expenses', 'Mis gastos', $waiting === 0 ? 'Sus anticipos y lo que ha pedido' : 'Lo que ha pedido y lo de su equipo que espera su respuesta', route('portal.expenses.show', $slug), $waiting === 0 ? null : $waiting);
        }

        return $waiting === 0 ? null : new WorkerSectionLink('expenses', 'Gastos de mi equipo', 'Lo de su equipo que espera su respuesta', route('portal.expenses.team.show', $slug), $waiting);
    }
}
