<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

use App\Modules\Organization\Enums\Gender;
use Carbon\CarbonImmutable;

/**
 * A person the company hires. The company never comes from here: it is the current one.
 */
final readonly class NewHireData
{
    /**
     * @param  string|null  $mobile  E.164 (`+525512345678`): a plus, the country code and the number.
     * @param  string|null  $area  The area's name: an area the company does not have yet is created.
     * @param  string|null  $jobCategory  With the level, a job grade of the pay scale: one the company does not have yet is created.
     * @param  string|null  $managerId  Their direct manager, an active person of the company.
     * @param  string  $gender  One of genders(), as RH records it at the hire (the IMSS alta asks it too): with it the
     *                          Roster places the person from their first day. Their CURP later confirms it.
     * @param  string|null  $rehireEmployeeId  Someone of the company who left and comes back as this hire, found by who they
     *                                         are and not by email (their record may have another email, or none).
     */
    public function __construct(
        public string $name,
        public string $email,
        public ?string $mobile,
        public string $workCenterId,
        public ?string $area,
        public string $jobTitle,
        public ?string $jobCategory,
        public ?string $jobLevel,
        public CarbonImmutable $hiredOn,
        public ?string $managerId,
        public string $gender,
        public ?string $rehireEmployeeId = null,
    ) {}

    /**
     * The genders a hire takes, by value, with the label RH reads.
     *
     * @return array<string, string>
     */
    public static function genders(): array
    {
        return array_combine(array_column(Gender::cases(), 'value'), array_map(fn (Gender $gender): string => $gender->label(), Gender::cases()));
    }
}
