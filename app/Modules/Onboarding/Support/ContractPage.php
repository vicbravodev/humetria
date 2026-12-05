<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Onboarding\Data\ContractTerms;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Recruitment\Contracts\HiredOffers;
use App\Modules\Signatures\Contracts\SignatureRecords;
use Carbon\CarbonImmutable;
use Closure;

/**
 * What «Contrato» sends to the browser: the contract as it reads today (its fractions, or what each one misses), and the
 * terms of «Completar contrato» as they stand, RH's or else the offer's, to start from them.
 */
final readonly class ContractPage
{
    public function __construct(private ContractSheet $sheet, private HiredOffers $offers, private SignatureRecords $records) {}

    /**
     * @param  string  $requestUrl  where «Pedir el acuse en su portal» posts
     * @param  Closure(string): string  $actaUrl  where the acta of an id is printed
     * @return array<string, mixed>
     */
    public function for(OnboardingFile $file, string $requestUrl, Closure $actaUrl): array
    {
        $draft = $this->sheet->for($file);
        $contract = EmploymentContract::query()->where('onboarding_file_id', $file->id)->first() ?? new EmploymentContract;
        $offer = $this->offers->forEmployee($file->employee_id);
        $cents = $contract->salary_cents ?? $offer?->salaryCents;

        return [
            'fileId' => $file->id,
            'person' => $draft->worker,
            'issuedOn' => CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString(),
            'contract' => [...$draft->text(), 'printable' => $draft->printable(), 'missing' => $draft->missing()],
            'acknowledgement' => $contract->acknowledgement(),
            'acta' => $this->acta($contract, $actaUrl),
            // «Pedir el acuse en su portal», while there is one to ask for.
            'requestUrl' => self::canAsk($draft, $contract, $file) ? $requestUrl : null,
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

    /**
     * How the acknowledgement in force was signed: its acta's level and folio, with where to print it; one made with the key
     * before the actas, with no acta to print (never «Confirmación sin firma»: the contract never took one). Null while none
     * is in force.
     *
     * @param  Closure(string): string  $actaUrl
     * @return array{level: string, folio: string|null, url: string|null}|null
     */
    private function acta(EmploymentContract $contract, Closure $actaUrl): ?array
    {
        if ($contract->acknowledgement()['state'] !== 'signed') {
            return null;
        }

        $id = $contract->acknowledged_signature_id;
        $acta = $id === null ? null : ($this->records->summaries([$id])[$id] ?? null);

        return $acta === null ? ['level' => 'Firmado con su llave', 'folio' => null, 'url' => null] : ['level' => $acta->levelLabel, 'folio' => $acta->folio, 'url' => $actaUrl($acta->id)];
    }

    /** Whether there is an acknowledgement to ask the person for: a whole contract, none in force, and «Mi ingreso» open. */
    public function askable(OnboardingFile $file): bool
    {
        $contract = EmploymentContract::query()->where('onboarding_file_id', $file->id)->first() ?? new EmploymentContract;

        return self::canAsk($this->sheet->for($file), $contract, $file);
    }

    private static function canAsk(ContractDraft $draft, EmploymentContract $contract, OnboardingFile $file): bool
    {
        return $draft->printable() && $contract->acknowledgement()['state'] !== 'signed' && $file->status->open();
    }
}
