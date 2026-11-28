<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\ContractTerms;
use App\Modules\Recruitment\Contracts\HiredOffers;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * RH writes on the contract of art. 25 LFT what the accepted offer does not say (or all of it, for a hire by hand); each
 * term left blank stays as the offer says it. The probation the contract ends up with is of 30 days at most, or of 180 for
 * a management post or a specialist (art. 39-A LFT), whoever wrote it. Logs carry ids only, never what the contract says.
 */
final readonly class FillContract
{
    public const int PROBATION_DAYS = 30;

    public const int SPECIALIST_PROBATION_DAYS = 180;

    public function __construct(private HiredOffers $offers) {}

    /** @throws ValidationException on `probation_days` when the law does not allow it. */
    public function handle(OnboardingFile $file, ContractTerms $terms): EmploymentContract
    {
        $offer = $this->offers->forEmployee($file->employee_id);
        $specialist = $terms->managementOrSpecialist ?? $offer->managementOrSpecialist ?? false;
        $probation = $terms->probationDays ?? $offer->probationDays ?? 0;

        if ($probation > ($specialist ? self::SPECIALIST_PROBATION_DAYS : self::PROBATION_DAYS)) {
            throw ValidationException::withMessages(['probation_days' => $specialist
                ? 'El periodo de prueba de un puesto de dirección o especializado es de 180 días a lo más.'
                : 'El periodo de prueba es de 30 días a lo más; hasta 180 solo en un puesto de dirección o especializado (art. 39-A LFT).']);
        }

        $contract = EmploymentContract::query()->firstOrCreate(['onboarding_file_id' => $file->id], ['tenant_id' => $file->tenant_id]);
        $contract->update($terms->columns());
        Log::info('onboarding.contract_filled', ['file_id' => $file->id]);

        return $contract;
    }
}
