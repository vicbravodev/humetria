<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Listeners;

use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Messaging\Events\WhatsAppMessageFailed;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * When the WhatsApp of a portal invitation fails for good (rule 9). The invitation goes by mail and by WhatsApp at once
 * (IssueAccessLink), so a person with an address already has it by mail: nothing more is sent, and the link keeps opening. A
 * person without one had only the WhatsApp: the link nothing carried stops opening, so they show as not invited and are invited
 * again. Whether the mail went is read from the address the person has now: one added or removed in the minutes between the
 * invitation and the failure is taken as if it had been there (or not) when it went. The demo is left as it is.
 */
final class FallBackToMail implements ShouldQueue
{
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function handle(WhatsAppMessageFailed $event): void
    {
        if (! $event->fallsBackToMail() || $event->invitation->type !== InvitationReference::WORKER_ACCESS_LINK) {
            return;
        }

        if (resolve(DemoCompanies::class)->isDemo($event->tenantId)) {
            Log::info('worker_access.fallback_unneeded', ['link_id' => $event->invitation->id, 'cause' => $event->cause->value]);

            return;
        }

        resolve(Companies::class)->enter($event->tenantId);
        $link = WorkerAccessLink::findPendingById($event->invitation->id);
        $person = $link === null ? null : resolve(Roster::class)->find($link->employee_id);

        if ($person !== null && $person->active && $person->email !== null) {
            Log::info('worker_access.fallback_unneeded', ['link_id' => $event->invitation->id, 'cause' => $event->cause->value]);

            return;
        }

        // A link nothing carried never arrived: it stops opening, so the person shows as not invited and is invited again.
        $link?->forceFill(['revoked_at' => CarbonImmutable::now()])->save();
        Log::info('worker_access.fallback_unavailable', ['link_id' => $event->invitation->id, 'cause' => $event->cause->value]);
    }
}
