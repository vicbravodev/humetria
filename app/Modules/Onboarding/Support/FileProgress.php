<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;

/**
 * Where a file stands: in review while a document waits for RH, complete once every required document is accepted and the
 * person acknowledged their contract as it reads today (design §7), collecting otherwise. A file without a required
 * document stays collecting: nothing was asked, nothing was delivered. A cancelled file stays cancelled: its person left.
 */
final readonly class FileProgress
{
    public function settle(OnboardingFile $file): void
    {
        if ($file->status === FileStatus::Cancelled) {
            return;
        }

        $documents = OnboardingDocument::query()->where('onboarding_file_id', $file->id)->get(['status', 'required']);
        $required = $documents->where('required', true);
        $status = match (true) { // @pest-mutate-ignore: TrueToFalse
            $documents->contains('status', DocumentStatus::Uploaded) => FileStatus::Review,
            $required->isNotEmpty() && $required->every('status', DocumentStatus::Accepted) && $this->acknowledged($file) => FileStatus::Complete,
            default => FileStatus::Collecting,
        };

        if ($status !== $file->status) {
            $file->update(['status' => $status, 'completed_at' => $status === FileStatus::Complete ? now() : null]);
        }
    }

    /** Whether the person acknowledged their contract and RH did not change its terms since. */
    private function acknowledged(OnboardingFile $file): bool
    {
        return EmploymentContract::query()->where('onboarding_file_id', $file->id)->first(['id', 'acknowledged_at', 'acknowledgement_outdated'])?->acknowledgement()['state'] === 'signed';
    }
}
