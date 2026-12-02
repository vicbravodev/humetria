<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Jobs;

use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Notifications\ContractAcknowledgementRequested;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the person that RH asks for the acknowledgement of their contract, by email and, when the company reaches them there,
 * by WhatsApp, both with the way to «Mi ingreso» (criterio C-17). They are read from Organization (Newcomers) when it is
 * sent; whoever left gets nothing. The mail goes first and then the WhatsApp (PortalNotices).
 */
final class SendContractAcknowledgementRequest implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'contract_to_acknowledge_v1';

    public function __construct(public readonly string $tenantId, public readonly string $fileId) {}

    public function handle(Companies $companies, Newcomers $people, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $file = OnboardingFile::query()->find($this->fileId);
        $person = $file === null ? null : $people->find($file->employee_id);

        if ($person === null || ! $person->active) {
            return;
        }

        if ($person->email !== null) {
            Notification::route('mail', $person->email)->notify(new ContractAcknowledgementRequested($company, $person->name, route('portal.onboarding.show', $company->slug)));
        }

        $notices->send(new PortalNotice(self::TEMPLATE, $person->id, 'portal.onboarding.show', [$company->tradeName], $this->fileId));
    }
}
