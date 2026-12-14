<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Contracts;

use App\Modules\Expenses\Data\ExpenseSnapshot;

/**
 * Where the current company stands with Gastos, for Humi: what waits and for whom, and what was proven this month. Counts
 * and whole cents only, never who asked, why, an RFC nor a folio.
 */
interface ExpenseOverview
{
    /** Whoever asks says whether the company uses Gastos: this only reads. */
    public function snapshot(): ExpenseSnapshot;

    /** How many of its decisions accounting undid this month in Mexico City (C-29): a count, for accounting alone to read. */
    public function undoneThisMonth(): int;
}
