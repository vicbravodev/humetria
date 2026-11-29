<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Jobs;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Notifications\DocumentRejected;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Emails the person that RH rejected one of their documents, while it is still rejected (one handed in again meanwhile gets
 * nothing). Their address is read from Organization (Newcomers: a hire has no gender until their CURP) when it is sent;
 * without one, nothing goes.
 */
final class SendDocumentRejected implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $documentId) {}

    public function handle(Companies $companies, Newcomers $people): void
    {
        $company = $companies->enter($this->tenantId);
        $document = OnboardingDocument::query()->where('status', DocumentStatus::Rejected)->find($this->documentId);
        $file = $document === null ? null : OnboardingFile::query()->find($document->onboarding_file_id);
        $person = $file === null ? null : $people->find($file->employee_id);

        if ($document === null || $document->rejection_reason === null || $person === null || $person->email === null) {
            return;
        }

        // ponytail: the portal's start until «Mi ingreso» exists (Task 27); then its own address.
        Notification::route('mail', $person->email)->notify(new DocumentRejected(
            $company, $person->name, $document->name, $document->rejection_reason->label(), $document->rejection_note, route('worker.home', $company->slug),
        ));
    }
}
