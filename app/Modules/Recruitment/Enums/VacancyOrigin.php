<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** Who started the vacancy: RH, or a requisition once approved. */
enum VacancyOrigin: string
{
    case Hr = 'hr';
    case Requisition = 'requisition';
}
