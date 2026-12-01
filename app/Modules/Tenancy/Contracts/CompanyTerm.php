<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Contracts;

use Carbon\CarbonImmutable;

/**
 * How long a company has access («Activa hasta»), as Billing moves it when the company pays: only forward, and never over what a
 * person decided (a restriction stays). Activating or reactivating by hand is the console's (ActivateTenant).
 */
interface CompanyTerm
{
    /**
     * Gives the company access until that moment, if it has less; a trial becomes an active company.
     *
     * @return bool whether it moved.
     */
    public function extendTo(string $tenantId, CarbonImmutable $until): bool;
}
