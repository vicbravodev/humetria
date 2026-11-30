<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Actions;

use App\Actions\RecordAudit;
use App\Modules\Billing\Contracts\WhatsAppQuota;
use App\Modules\Messaging\Contracts\ChannelPicker;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Data\InvitationOutcome;
use App\Modules\WorkerAccess\Enums\LinkKind;
use App\Modules\WorkerAccess\Notifications\WorkerInvitation;
use App\Modules\WorkerAccess\Support\PortalPeople;
use App\Modules\WorkerAccess\Support\PortalPerson;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * RH issues a person the link to enter and create their key (CUJ 1): good once and for 48 hours, revoking every link of theirs
 * that still opened. Emailed to the person, and then RH never gets it: RH may not create a key as them. Only when the person
 * has no email is the address returned, for RH to deliver by hand, and the audit trail says RH delivered it. The token
 * exists in clear only in the address: never in the log, the audit trail or the queue.
 *
 * The person is reached through the company's channels like a survey invitation (ChannelPicker): WhatsApp when the company puts
 * it first and `whatsapp.templates.worker_invite_v1` is on (Meta approved the template), with one message held from the quota;
 * otherwise, or when the quota is used up, by mail. The mail is essential: it goes even when no channel of the company reaches the
 * person.
 */
final readonly class IssueAccessLink
{
    public function __construct(
        private PortalPeople $people,
        private Roster $roster,
        private Companies $companies,
        private CreateAccessLink $create,
        private RecordAudit $audit,
        private ChannelPicker $channels,
        private WhatsAppQuota $whatsApp,
    ) {}

    public function handle(string $employeeId, int $issuedBy): InvitationOutcome
    {
        $person = $this->people->find($employeeId);

        if ($person === null || ! $person->active) {
            return new InvitationOutcome(InvitationOutcome::UNAVAILABLE);
        }

        $byRh = $person->email === null;

        [$link, $url] = DB::transaction(function () use ($person, $issuedBy, $byRh): array {
            $issued = $this->create->handle($person->id, LinkKind::Issued, $issuedBy);
            $this->audit->handle('worker_access.link_issued', $issued[0], ['employee_id' => $person->id, 'delivered_by_rh' => $byRh]);

            return $issued;
        });

        Log::info('worker_access.link_issued', ['link_id' => $link->id, 'employee_id' => $person->id, 'delivered_by_rh' => $byRh]);

        if ($person->email === null) {
            return new InvitationOutcome(InvitationOutcome::WITHOUT_EMAIL, $url);
        }

        // Sent now, never queued: the plain token must not reach the queue. A link whose invitation did not go out never
        // arrived: it is revoked, so nobody counts the person as invited and a retry or the next batch sends a new one.
        $reference = new InvitationReference(InvitationReference::WORKER_ACCESS_LINK, $link->id, InvitationReference::WORKER_ACCESS, $link->id);

        try {
            Notification::routes($this->routes($person, $person->email))->notify(new WorkerInvitation($url, $person->name, $this->companies->current(), $reference));
        } catch (Throwable $failure) {
            $link->forceFill(['revoked_at' => CarbonImmutable::now()])->save();
            Log::info('worker_access.link_revoked_unsent', ['link_id' => $link->id, 'employee_id' => $person->id]);

            throw $failure;
        }

        return new InvitationOutcome(InvitationOutcome::SENT);
    }

    /**
     * A hire still incomplete (PortalPeople) is not on the Roster, which alone holds the mobile: they are reached by mail.
     *
     * @return array<string, string>
     */
    private function routes(PortalPerson $person, string $email): array
    {
        $mobile = $this->roster->find($person->id)?->mobile;
        $routes = $this->channels->route($email, $mobile, config()->boolean('whatsapp.templates.worker_invite_v1'));

        if (isset($routes['whatsapp']) && ! $this->whatsApp->tryReserve(1)) {
            $routes = $this->channels->route($email, $mobile, false);
        }

        return $routes === [] ? ['mail' => $email] : $routes;
    }
}
