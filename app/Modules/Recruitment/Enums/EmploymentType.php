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

    /** As the public page writes it (the panel's labels, resources/js/lib/recruitment/vacancies.ts). */
    public function label(): string
    {
        return match ($this) {
            self::FullTime => 'Tiempo completo',
            self::PartTime => 'Medio tiempo',
            self::Contractor => 'Por honorarios',
            self::Temporary => 'Temporal',
            self::Intern => 'Prácticas profesionales',
            self::PerDiem => 'Por día',
            self::Other => 'Otro',
        };
    }
}
