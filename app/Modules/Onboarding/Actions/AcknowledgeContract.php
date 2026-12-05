<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\ContractDraft;
use App\Modules\Onboarding\Support\FileProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The person acknowledged in their portal that they received and read their contract, with an acta of signature (spec «Firma
 * por documento» §7, criterio C-16): it keeps the acta's id, when, and the SHA-256 and the exact text (encrypted) of the
 * contract as it read when signed, `$draft`, the one the acta froze. Its caller (ContractSignableSource) holds the file's lock
 * and checked that the contract still reads so. The key of an acknowledgement made before the actas is no longer written. It
 * does not stand for their signature on paper. Only a change RH makes to the terms outdates it (FillContract). Logs carry ids only.
 */
final readonly class AcknowledgeContract
{
    public function __construct(private FileProgress $progress) {}

    public function handle(OnboardingFile $file, ContractDraft $draft, string $signatureId): void
    {
        DB::transaction(function () use ($file, $draft, $signatureId): void {
            EmploymentContract::query()->where('onboarding_file_id', $file->id)->sole()->update([
                'acknowledged_credential_id' => null, 'acknowledged_signature_id' => $signatureId, 'acknowledged_at' => now(), 'acknowledged_sha256' => $draft->sha256(),
                'acknowledged_text' => $draft->text(), 'acknowledgement_outdated' => false,
            ]);
            $this->progress->settle($file);
            Log::info('onboarding.contract_acknowledged', ['file_id' => $file->id, 'signature_id' => $signatureId]);
        });
    }
}
