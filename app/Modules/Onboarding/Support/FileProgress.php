<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;

/**
 * Where a file stands, from its documents: in review while one waits for RH, complete once every required one is
 * accepted, collecting otherwise. A file without a required document stays collecting: nothing was asked, nothing was
 * delivered.
 */
final class FileProgress
{
    public static function settle(OnboardingFile $file): void
    {
        $documents = OnboardingDocument::query()->where('onboarding_file_id', $file->id)->get(['status', 'required']);
        $required = $documents->where('required', true);
        // ponytail: complete on the documents alone; the printed contract and its acknowledgement (Task 28) join here.
        $status = match (true) {
            $documents->contains('status', DocumentStatus::Uploaded) => FileStatus::Review,
            $required->isNotEmpty() && $required->every('status', DocumentStatus::Accepted) => FileStatus::Complete,
            default => FileStatus::Collecting,
        };

        if ($status !== $file->status) {
            $file->update(['status' => $status, 'completed_at' => $status === FileStatus::Complete ? now() : null]);
        }
    }
}
