<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Contracts;

use App\Modules\Assistant\Data\AssistantScope;

/**
 * A reader that spans several modules of the company (Firmas): its line is told only where it means something, a company
 * with one of them and a person who sees the area of one. A reader of one module says it in `ComplianceReaders` instead.
 */
interface ToldWhereItApplies
{
    public function appliesTo(AssistantScope $scope): bool;
}
