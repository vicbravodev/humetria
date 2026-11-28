<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\ContractSheet;
use App\Modules\Onboarding\Support\FileProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The person acknowledges in their portal, with their key, that they received and read their contract (design §7). It
 * keeps the key that signed, when, the SHA-256 and the exact text (encrypted) of the contract they read; it does not stand
 * for their signature on paper. They acknowledge the contract as it reads now: one that changed since they read it (`changed`) is read again, one
 * still missing a fraction (`incomplete`) cannot be acknowledged. Only a change RH makes to the terms outdates it (FillContract). Logs carry the file's id only.
 */
final readonly class AcknowledgeContract
{
    public function __construct(private ContractSheet $sheet, private FileProgress $progress) {}

    /**
     * @param  string  $credentialId  the person's key that signed (WorkerAccess's id of it)
     * @param  string  $read  the SHA-256 of the contract the person was shown
     * @return 'acknowledged'|'changed'|'incomplete'
     */
    public function handle(OnboardingFile $file, string $credentialId, string $read): string
    {
        return DB::transaction(function () use ($file, $credentialId, $read): string {
            $locked = OnboardingFile::query()->whereKey($file->id)->lockForUpdate()->sole();
            $draft = $this->sheet->for($locked);

            if (! $draft->printable()) {
                return 'incomplete';
            }

            if (! hash_equals($draft->sha256(), $read)) {
                return 'changed';
            }

            EmploymentContract::query()->where('onboarding_file_id', $locked->id)->sole()->update([
                'acknowledged_credential_id' => $credentialId, 'acknowledged_at' => now(), 'acknowledged_sha256' => $read,
                'acknowledged_text' => $draft->text(), 'acknowledgement_outdated' => false,
            ]);
            $this->progress->settle($locked);
            Log::info('onboarding.contract_acknowledged', ['file_id' => $locked->id]);

            return 'acknowledged';
        });
    }
}
