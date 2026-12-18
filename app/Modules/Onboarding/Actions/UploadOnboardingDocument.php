<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\DocumentCurp;
use App\Modules\Onboarding\Support\FileProgress;
use App\Modules\Onboarding\Support\OnboardingFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use SplFileInfo;
use Throwable;

/**
 * The person hands in a document of their file from their portal: one still to hand in, one RH sent back (which clears RH's
 * reason) or one still waiting for review (they changed their mind). An accepted one stays as RH accepted it. The file they
 * replace leaves the disk once the new one is kept, and the file then says where it stands. The PDF of the «CURP» document
 * leaves the CURP it carries on the document (DocumentCurp); any other file in its place, none.
 */
final readonly class UploadOnboardingDocument
{
    public function __construct(private OnboardingFiles $files, private FileProgress $progress, private DocumentCurp $curp) {}

    /**
     * @throws ValidationException on `file` when it is not a PDF nor a photo, is too big, the document was accepted, or the
     *                             company's storage cannot take it now (as Apply answers a CV it cannot keep).
     */
    public function handle(OnboardingDocument $document, SplFileInfo $file, string $originalName): void
    {
        try {
            $stored = $this->files->store($file, $document->tenant_id);
            // Read before it is kept, from the file at hand: a PDF of the «CURP» document gives RH and «Mi ingreso» its CURP.
            $readCurp = $this->curp->read($file, $stored['mime'], $document->name);
        } catch (RuntimeException) {
            Log::warning('onboarding.document_refused', ['document_id' => $document->id, 'reason' => 'storage']);

            throw ValidationException::withMessages(['file' => 'Por ahora no podemos recibir su archivo. Inténtelo de nuevo más tarde.']);
        }

        try {
            $replaced = DB::transaction(function () use ($document, $stored, $originalName, $readCurp): ?string {
                $locked = OnboardingDocument::query()->whereKey($document->id)->lockForUpdate()->sole();

                if ($locked->status === DocumentStatus::Accepted) {
                    throw ValidationException::withMessages(['file' => 'Este documento ya fue aceptado.']);
                }

                $replaced = $locked->path;
                $locked->update([
                    'status' => DocumentStatus::Uploaded, 'path' => $stored['path'], 'mime' => $stored['mime'], 'bytes' => $stored['bytes'],
                    'original_name' => mb_substr(basename(str_replace('\\', '/', $originalName)), 0, 255), 'uploaded_at' => now(),
                    'reviewed_at' => null, 'reviewed_by_user_id' => null, 'rejection_reason' => null, 'rejection_note' => null,
                    'read_curp' => $readCurp,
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
