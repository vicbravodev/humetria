<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Data;

/**
 * A work center as a NOM-035 report names it (num. 7.7 a): the company's legal name and RFC, the center's name, its
 * address in one line and its main activity. Its municipality, state and postal code apart, for what places it on a map
 * without its street (a public job posting). Its employer registration with the IMSS, for the record of the working day
 * (Disposiciones de la STPS, Cuarta II): its own or, without one, the company's; null while neither has one.
 */
final readonly class WorkCenterProfile
{
    public function __construct(
        public string $id,
        public string $name,
        public string $legalName,
        public string $rfc,
        public string $address,
        public string $mainActivity,
        public string $municipality,
        /** The state's name («Nuevo León»). */
        public string $state,
        public string $postalCode,
        public ?string $employerRegistration = null,
        /** Whether that registration is the company's, which the center uses for lack of its own. */
        public bool $employerRegistrationIsCompanys = false,
    ) {}
}
