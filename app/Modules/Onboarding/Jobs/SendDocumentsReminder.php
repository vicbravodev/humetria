<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Jobs;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Notifications\OnboardingDocumentsReminder;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Reminds the person how many documents of their file they still owe, by email and, when the company reaches them there, by
 * WhatsApp (criterio C-18). Queued by the daily task (RemindNewcomers). The file is read again when it runs: one no longer open,
 * or with nothing left to hand in, reminds of nothing; whoever left gets nothing. The mail goes first and then the WhatsApp.
 */
final class SendDocumentsReminder implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'onboarding_documents_reminder_v1';

    public function __construct(public readonly string $tenantId, public readonly string $fileId) {}

    public function handle(Companies $companies, Newcomers $people, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $file = OnboardingFile::inProgress()->find($this->fileId);
        $owed = $file === null ? 0 : OnboardingDocument::query()->where('onboarding_file_id', $file->id)->whereIn('status', [DocumentStatus::Pending, DocumentStatus::Rejected])->count();
        $person = $file === null ? null : $people->find($file->employee_id);

        if ($owed === 0 || $person === null || ! $person->active) {
            return;
        }

        if ($person->email !== null) {
            Notification::route('mail', $person->email)->notify(new OnboardingDocumentsReminder($company, $person->name, $owed, route('portal.onboarding.show', $company->slug)));
        }

        $notices->send(new PortalNotice(self::TEMPLATE, $person->id, 'portal.onboarding.show', [(string) $owed, $company->tradeName], $this->fileId));
    }
}
