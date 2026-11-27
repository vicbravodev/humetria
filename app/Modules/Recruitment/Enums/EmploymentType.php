<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Enums;

/** The employment type of the job, with the values of the catalog of Google for Jobs (employmentType). */
enum EmploymentType: string
{
    case FullTime = 'FULL_TIME';
    case PartTime = 'PART_TIME';
    case Contractor = 'CONTRACTOR';
    case Temporary = 'TEMPORARY';
    case Intern = 'INTERN';
    case PerDiem = 'PER_DIEM';
    case Other = 'OTHER';
}
