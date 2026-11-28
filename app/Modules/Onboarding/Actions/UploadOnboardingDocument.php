<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\FileProgress;
use App\Modules\Onboarding\Support\OnboardingFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Throwable;

/**
 * The person hands in a document of their file from their portal: one still to hand in, one RH sent back (which clears RH's
 * reason) or one still waiting for review (they changed their mind). An accepted one stays as RH accepted it. The file they
 * replace leaves the disk once the new one is kept, and the file then says where it stands.
 */
final readonly class UploadOnboardingDocument
{
    public function __construct(private OnboardingFiles $files, private FileProgress $progress) {}

    /** @throws ValidationException on `file` when it is not a PDF nor a photo, is too big, or the document was accepted. */
    public function handle(OnboardingDocument $document, SplFileInfo $file, string $originalName): void
    {
        $stored = $this->files->store($file, $document->tenant_id);

        try {
            $replaced = DB::transaction(function () use ($document, $stored, $originalName): ?string {
                $locked = OnboardingDocument::query()->whereKey($document->id)->lockForUpdate()->sole();

                if ($locked->status === DocumentStatus::Accepted) {
                    throw ValidationException::withMessages(['file' => 'Este documento ya fue aceptado.']);
                }

                $replaced = $locked->path;
                $locked->update([
                    'status' => DocumentStatus::Uploaded, 'path' => $stored['path'], 'mime' => $stored['mime'], 'bytes' => $stored['bytes'],
                    'original_name' => mb_substr(basename(str_replace('\\', '/', $originalName)), 0, 255), 'uploaded_at' => now(),
                    'reviewed_at' => null, 'reviewed_by_user_id' => null, 'rejection_reason' => null, 'rejection_note' => null,
                ]);
                $this->progress->settle(OnboardingFile::query()->whereKey($locked->onboarding_file_id)->lockForUpdate()->sole());

                return $replaced;
            });
        } catch (Throwable $failed) {
            $this->files->delete($stored['path']);

            throw $failed;
        }

        if ($replaced !== null) {
            $this->files->delete($replaced);
        }

        Log::info('onboarding.document_uploaded', ['document_id' => $document->id, 'file_id' => $document->onboarding_file_id]);
        $document->refresh();
    }
}
