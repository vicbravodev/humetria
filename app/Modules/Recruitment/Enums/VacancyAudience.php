<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** Who may apply: people from outside, the company's own people, or both. */
enum VacancyAudience: string
{
    case External = 'external';
    case Internal = 'internal';
    case Both = 'both';
}
