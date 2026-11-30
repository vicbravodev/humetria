<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Enums;

/**
 * Whom a policy of expenses goes to (diseño §5.5). The most specific wins: job grade, then staff group, then the whole
 * company.
 */
enum PolicyScope: string
{
    case Default = 'default';
    case StaffGroup = 'staff_group';
    case JobGrade = 'job_grade';
}
