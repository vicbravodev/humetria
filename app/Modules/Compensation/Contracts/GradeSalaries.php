<?php

declare(strict_types=1);

namespace App\Modules\Compensation\Contracts;

use App\Modules\Compensation\Data\GradeSalaryData;

/**
 * The tabulator of the current company, as other modules read it: the daily salary of a category and level.
 */
interface GradeSalaries
{
    /**
     * The salary in force today (the company's date) of that category and level, whatever the case or the spaces around
     * them: the one with the latest start not after today. Null when the company has no such grade or it has no salary yet.
     */
    public function current(string $category, string $level): ?GradeSalaryData;
}
