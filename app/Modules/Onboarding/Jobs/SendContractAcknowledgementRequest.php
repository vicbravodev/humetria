<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Jobs;

use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Notifications\ContractAcknowledgementRequested;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Emails the person that RH asks for the acknowledgement of their contract, with the way to «Mi ingreso». Their address is
 * read from Organization (Newcomers) when it is sent; without one, nothing goes.
 */
final class SendContractAcknowledgementRequest implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $fileId) {}

    public function handle(Companies $companies, Newcomers $people): void
    {
        $company = $companies->enter($this->tenantId);
        $file = OnboardingFile::query()->find($this->fileId);
        $person = $file === null ? null : $people->find($file->employee_id);

        if ($person === null || $person->email === null) {
            return;
        }

        Notification::route('mail', $person->email)->notify(new ContractAcknowledgementRequested($company, $person->name, route('portal.onboarding.show', $company->slug)));
    }
}
