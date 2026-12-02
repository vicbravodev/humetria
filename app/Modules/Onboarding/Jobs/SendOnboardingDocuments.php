<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Jobs;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Notifications\OnboardingDocumentsRequested;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Asks the person for the documents of their file, by email and, when the company reaches them there, by WhatsApp (criterio
 * C-17). Queued 5 minutes after the file opens (OpenOnboardingFile), so the invitation to the portal goes first. The file is
 * read again when it runs: one no longer open, or with nothing left to hand in, asks nothing; whoever left gets nothing. The
 * person is read from Organization (Newcomers); the WhatsApp reads the Roster, so whoever came on an incomplete roster gets
 * the mail alone. The mail goes first and then the WhatsApp (PortalNotices).
 */
final class SendOnboardingDocuments implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'onboarding_documents_v1';

    public function __construct(public readonly string $tenantId, public readonly string $fileId) {}

    public function handle(Companies $companies, Newcomers $people, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $file = OnboardingFile::inProgress()->find($this->fileId);
        $owed = $file !== null && OnboardingDocument::query()->where('onboarding_file_id', $file->id)->whereIn('status', [DocumentStatus::Pending, DocumentStatus::Rejected])->exists();
        $person = $file === null ? null : $people->find($file->employee_id);

        if (! $owed || $person === null || ! $person->active) {
            return;
        }

        if ($person->email !== null) {
            Notification::route('mail', $person->email)->notify(new OnboardingDocumentsRequested($company, $person->name, route('portal.onboarding.show', $company->slug)));
        }

        $notices->send(new PortalNotice(self::TEMPLATE, $person->id, 'portal.onboarding.show', [$company->tradeName], $this->fileId));
    }
}
