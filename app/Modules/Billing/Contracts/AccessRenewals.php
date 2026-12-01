<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/** Whether the nightly renewal will move the access of a company on by itself, before the date it has runs out. */
interface AccessRenewals
{
    public function renewsPast(string $tenantId, CarbonImmutable $endsAt): bool;
}
