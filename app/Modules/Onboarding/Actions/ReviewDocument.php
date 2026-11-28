<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\RejectionReason;
use App\Modules\Onboarding\Jobs\SendDocumentRejected;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\FileProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * RH accepts a document the person handed in, or rejects it with its reason and, if it wants, what to correct: the person
 * gets an email with both and hands in another from their portal. Only a document waiting for review is reviewed; a
 * second click finds it already reviewed and changes nothing. The file then says where it stands.
 */
final readonly class ReviewDocument
{
    public function __construct(private FileProgress $progress) {}

    /** Whether it was reviewed now (false when it was not waiting for review). */
    public function handle(OnboardingDocument $document, ?RejectionReason $rejection, ?string $note, int $by): bool
    {
        $reviewed = DB::transaction(function () use ($document, $rejection, $note, $by): bool {
            $locked = OnboardingDocument::query()->whereKey($document->id)->lockForUpdate()->sole();

            if ($locked->status !== DocumentStatus::Uploaded) {
                return false;
            }

            $locked->update([
                'status' => $rejection === null ? DocumentStatus::Accepted : DocumentStatus::Rejected,
                'reviewed_at' => now(), 'reviewed_by_user_id' => $by,
                'rejection_reason' => $rejection, 'rejection_note' => $rejection === null ? null : $note,
            ]);
            $this->progress->settle(OnboardingFile::query()->whereKey($locked->onboarding_file_id)->lockForUpdate()->sole());

            if ($rejection !== null) {
                SendDocumentRejected::dispatch($locked->tenant_id, $locked->id);
            }

            return true;
        });

        if ($reviewed) {
            Log::info($rejection === null ? 'onboarding.document_accepted' : 'onboarding.document_rejected', ['document_id' => $document->id, 'file_id' => $document->onboarding_file_id, 'reason' => $rejection?->value, 'by' => $by]);
        }

        $document->refresh();

        return $reviewed;
    }
}
