<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Contracts;

/**
 * Whether the current company asks to authorize overtime (criterio 2.10), the company or any of its centers: only then does
 * the menu offer «Horas extra».
 */
interface OvertimeAuthorization
{
    public function required(): bool;
}
