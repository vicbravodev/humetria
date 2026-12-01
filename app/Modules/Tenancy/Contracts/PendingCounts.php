<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Contracts;

use App\Models\User;

/**
 * How much waits for a person in each tool of the current company (the inbox of Pendientes), for whoever only needs the
 * figures: counts by tool, never what a row says or where it leads.
 */
interface PendingCounts
{
    /**
     * @return array<string, int> tool => count, only of the tools that apply to the person in a company that has them
     */
    public function counts(User $user): array;
}
