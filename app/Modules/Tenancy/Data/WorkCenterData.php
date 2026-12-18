<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Data;

use App\Modules\Tenancy\Enums\MexicanState;
use App\Modules\Tenancy\Support\MexicanTimezones;

/**
 * What a person fills in for a work center. The company never comes from here: it is the current one.
 */
final readonly class WorkCenterData
{
    public function __construct(
        public string $name,
        public string $street,
        public string $exteriorNumber,
        public ?string $interiorNumber,
        public string $neighborhood,
        public string $postalCode,
        public string $municipality,
        public MexicanState $state,
        public string $mainActivity,
        /** The IANA zone chosen; null to take the one the state and the municipality suggest. */
        public ?string $timezone = null,
        /** Its own employer registration with the IMSS, a letter and ten digits; null uses the company's. */
        public ?string $employerRegistration = null,
    ) {}

    /**
     * @return array{name: string, street: string, exterior_number: string, interior_number: string|null, neighborhood: string, postal_code: string, municipality: string, state: MexicanState, main_activity: string, timezone: string, employer_registration: string|null}
     */
    public function attributes(): array
    {
        return [
            'name' => $this->name,
            'street' => $this->street,
            'exterior_number' => $this->exteriorNumber,
            'interior_number' => $this->interiorNumber,
            'neighborhood' => $this->neighborhood,
            'postal_code' => $this->postalCode,
            'municipality' => $this->municipality,
            'state' => $this->state,
            'main_activity' => $this->mainActivity,
            'timezone' => $this->timezone ?? MexicanTimezones::suggest($this->state, $this->municipality),
            'employer_registration' => $this->employerRegistration,
        ];
    }
}
