<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Data\ContractTerms;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\ContractSheet;
use App\Modules\Onboarding\Support\FileProgress;
use App\Modules\Recruitment\Contracts\HiredOffers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * RH writes on the contract of art. 25 LFT what the accepted offer does not say (or all of it, for a hire by hand); each
 * term left blank stays as the offer says it. The probation the contract ends up with is of 30 days at most, or of 180 for
 * a management post or a specialist (art. 39-A LFT), whoever wrote it. A change that leaves the text different from the one
 * the person acknowledged outdates that acknowledgement and reopens their file to sign again. Logs carry ids only.
 */
final readonly class FillContract
{
    public const int PROBATION_DAYS = 30; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public const int SPECIALIST_PROBATION_DAYS = 180; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private HiredOffers $offers, private ContractSheet $sheet, private FileProgress $progress) {}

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

        return DB::transaction(function () use ($file, $terms): EmploymentContract {
            $locked = OnboardingFile::query()->whereKey($file->id)->lockForUpdate()->sole();
            $contract = EmploymentContract::query()->firstOrCreate(['onboarding_file_id' => $locked->id], ['tenant_id' => $locked->tenant_id]);
            $contract->update($terms->columns());

            if ($contract->acknowledged_text !== null) {
                // The text as RH's change leaves it, against the one the person acknowledged: only here does it go out of date.
                $contract->update(['acknowledgement_outdated' => $this->sheet->for($locked)->text() !== $contract->acknowledged_text]);
                $this->reopen($locked);
            }

            Log::info('onboarding.contract_filled', ['file_id' => $locked->id]);

            return $contract;
        });
    }

    /**
     * Settles the file, which reopens «Mi ingreso» for a new acknowledgement when it was complete; not while the person has
     * another file open (one open per person): then RH sees the acknowledgement pending.
     */
    private function reopen(OnboardingFile $file): void
    {
        $anotherOpen = $file->status === FileStatus::Complete && OnboardingFile::inProgress()->where('employee_id', $file->employee_id)
            ->whereKeyNot($file->id)->exists();

        if (! $anotherOpen) {
            $this->progress->settle($file);
        }
    }
}
