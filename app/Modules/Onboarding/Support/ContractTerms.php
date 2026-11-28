<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use Carbon\CarbonImmutable;

/**
 * What RH writes on a contract of art. 25 LFT («Completar contrato»): each one null means «what the accepted offer says».
 * The salary is in cents, per `salaryUnit` (HOUR, DAY, WEEK, MONTH or YEAR).
 */
final readonly class ContractTerms
{
    public const array CONTRACT_TYPES = ['indefinite', 'fixed_term', 'specific_work', 'seasonal', 'initial_training'];

    public const array SALARY_UNITS = ['HOUR', 'DAY', 'WEEK', 'MONTH', 'YEAR'];

    public function __construct(
        public ?string $contractType = null,
        public ?CarbonImmutable $endsOn = null,
        public ?int $probationDays = null,
        public ?bool $managementOrSpecialist = null,
        public ?string $services = null,
        public ?string $schedule = null,
        public ?int $salaryCents = null,
        public ?string $salaryUnit = null,
        public ?string $payDay = null,
        public ?string $payPlace = null,
    ) {}

    /**
     * The columns of the contract they fill.
     *
     * @return array<string, mixed>
     */
    public function columns(): array
    {
        return [
            'contract_type' => $this->contractType, 'ends_on' => $this->endsOn?->toDateString(), 'probation_days' => $this->probationDays,
            'management_or_specialist' => $this->managementOrSpecialist, 'services' => $this->services, 'schedule' => $this->schedule,
            'salary_cents' => $this->salaryUnit === null ? null : $this->salaryCents, 'salary_unit' => $this->salaryCents === null ? null : $this->salaryUnit,
            'pay_day' => $this->payDay, 'pay_place' => $this->payPlace,
        ];
    }
}
