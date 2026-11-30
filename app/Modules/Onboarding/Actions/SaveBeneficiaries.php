<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingFile;
use Illuminate\Support\Facades\Log;

/**
 * Who receives the person's pending salary and benefits if they die (art. 501), with what share: encrypted on the contract
 * of their file. The request already checked that the shares add up to 100; none at all is allowed while they decide.
 */
final readonly class SaveBeneficiaries
{
    /** @param  list<array{name: string, relationship: string, percent: int}>  $beneficiaries */
    public function handle(OnboardingFile $file, array $beneficiaries): void
    {
        EmploymentContract::query()->createOrFirst(['onboarding_file_id' => $file->id], ['tenant_id' => $file->tenant_id])
            ->update(['beneficiaries' => $beneficiaries]);

        Log::info('onboarding.beneficiaries_saved', ['file_id' => $file->id, 'beneficiaries' => count($beneficiaries)]);
    }
}
