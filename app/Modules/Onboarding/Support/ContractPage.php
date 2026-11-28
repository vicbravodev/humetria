<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Recruitment\Contracts\HiredOffers;
use Carbon\CarbonImmutable;

/**
 * What «Contrato» sends to the browser: the contract as it reads today (its fractions, or what each one misses), and the
 * terms of «Completar contrato» as they stand, RH's or else the offer's, to start from them.
 */
final readonly class ContractPage
{
    public function __construct(private ContractSheet $sheet, private HiredOffers $offers) {}

    /**
     * @return array<string, mixed>
     */
    public function for(OnboardingFile $file): array
    {
        $draft = $this->sheet->for($file);
        $contract = EmploymentContract::query()->where('onboarding_file_id', $file->id)->first() ?? new EmploymentContract;
        $offer = $this->offers->forEmployee($file->employee_id);
        $cents = $contract->salary_cents ?? $offer?->salaryCents;

        return [
            'fileId' => $file->id,
            'person' => $draft->worker,
            'issuedOn' => CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString(),
            'contract' => [
                'title' => $draft->title,
                'intro' => $draft->intro,
                'closing' => $draft->closing,
                'employer' => $draft->employer,
                'center' => $draft->center,
                'fractions' => $draft->clauses(),
                'printable' => $draft->printable(),
                'missing' => $draft->missing(),
            ],
            'terms' => [
                'contractType' => $contract->contract_type ?? $offer?->contractType,
                'endsOn' => $contract->ends_on?->toDateString(),
                'probationDays' => $contract->probation_days ?? $offer?->probationDays,
                'managementOrSpecialist' => $contract->management_or_specialist ?? $offer->managementOrSpecialist ?? false,
                'services' => $contract->services ?? $offer?->description,
                'schedule' => $contract->schedule ?? $offer?->schedule,
                'salary' => $cents === null ? null : number_format($cents / 100, 2, '.', ''),
                'salaryUnit' => $contract->salary_unit ?? $offer?->salaryUnit,
                'payDay' => $contract->pay_day,
                'payPlace' => $contract->pay_place,
            ],
            'contractTypes' => array_map(fn (string $value): array => ['value' => $value, 'label' => ContractSheet::typeLabel($value)], ContractTerms::CONTRACT_TYPES),
            'salaryUnits' => array_map(fn (string $value): array => ['value' => $value, 'label' => ContractSheet::UNITS[$value]], ContractTerms::SALARY_UNITS),
        ];
    }
}
