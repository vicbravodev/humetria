<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerSection;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;

/** «Mis gastos» in the person's start, only when their work center has Gastos on. */
final readonly class ExpensesWorkerSection implements WorkerSection
{
    public function __construct(private Companies $companies, private CenterAccess $access) {}

    public function for(WorkerIdentity $person): ?WorkerSectionLink
    {
        if (! $this->access->enabledFor($person->employeeId)) {
            return null;
        }

        return new WorkerSectionLink('expenses', 'Mis gastos', 'Sus anticipos y lo que ha pedido', route('portal.expenses.show', $this->companies->current()->slug));
    }
}
