<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerSection;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;

/**
 * «Mis gastos» in the person's start when their work center has Gastos on, while something they asked for is not resolved
 * (final ruling #1), or while they keep expenses to ask for later (frozen, plan «Por enviar» §5), with how many requests of their team wait for them. A manager whose own center has it off
 * still sees their team's, while any waits; a company without Gastos, nothing.
 */
final readonly class ExpensesWorkerSection implements WorkerSection
{
    public function __construct(private Companies $companies, private CenterAccess $access) {}

    public function for(WorkerIdentity $person): ?WorkerSectionLink
    {
        $company = $this->companies->current();

        if ($company->stopped('expenses')) {
            return null;
        }

        $slug = $company->slug;
        $waiting = PortalTeamPages::pendingFor($person->employeeId);

        if ($this->access->enabledFor($person->employeeId) || PortalPages::hasOpen($person->employeeId) || ExpenseDraft::query()->where('employee_id', $person->employeeId)->exists()) {
            return new WorkerSectionLink('expenses', 'Mis gastos', $waiting === 0 ? 'Sus anticipos y lo que ha pedido' : 'Lo que ha pedido y lo de su equipo que espera su respuesta', route('portal.expenses.show', $slug), $waiting === 0 ? null : $waiting);
        }

        return $waiting === 0 ? null : new WorkerSectionLink('expenses', 'Gastos de mi equipo', 'Lo de su equipo que espera su respuesta', route('portal.expenses.team.show', $slug), $waiting);
    }
}
