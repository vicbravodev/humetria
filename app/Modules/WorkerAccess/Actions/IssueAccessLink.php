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
use App\Modules\WorkerAccess\Support\KeyAllowance;
use App\Modules\WorkerAccess\Support\PortalPeople;
use App\Modules\WorkerAccess\Support\PortalPerson;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * RH issues a person the link to enter and create their key (CUJ 1): good once and for 48 hours, revoking every link of theirs
 * that still opened. Sent to the person, and then RH never gets it: RH may not create a key as them. Only when nothing reaches
 * the person (no email, and no WhatsApp for them) is the address returned, for RH to deliver by hand, and the audit trail says
 * RH delivered it. The token
 * exists in clear only in the address: never in the log, the audit trail or the queue.
 *
 * The person is reached through the company's channels like a survey invitation (ChannelPicker): WhatsApp when the company puts
 * it first and `whatsapp.templates.worker_invite_v2` is on (Meta approved the template), with one message held from the quota;
 * otherwise, or when the quota is used up, by mail. The mail is essential: it goes even when no channel of the company reaches the
 * person. A person without email is reached by WhatsApp the same way.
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

    /**
     * @param  bool  $handOver  whether RH is there to hand the link over when nothing reaches the person; a queued batch is not,
     *                          and then no link is made (`unreachable`).
     */
    public function handle(string $employeeId, int $issuedBy, bool $handOver = true): InvitationOutcome
    {
        $person = $this->people->find($employeeId);

        if ($person === null || ! $person->active) {
            return new InvitationOutcome(InvitationOutcome::UNAVAILABLE);
        }

        // Decided before the link exists: whether a channel reaches the person or RH delivers it.
        $routes = $this->routes($person);
        $byRh = $routes === [];

        if ($byRh && ! $handOver) {
            return new InvitationOutcome(InvitationOutcome::UNREACHABLE);
        }

        // RH may not hold a link that adds a key beside the person's own: with one in use, only a reissue (which stops it) does.
        if ($byRh && KeyAllowance::hasKey($person->id)) {
            return new InvitationOutcome(InvitationOutcome::HAS_KEY);
        }

        [$link, $url] = DB::transaction(function () use ($person, $issuedBy, $byRh): array {
            $issued = $this->create->handle($person->id, LinkKind::Issued, $issuedBy);
            $this->audit->handle('worker_access.link_issued', $issued[0], ['employee_id' => $person->id, 'delivered_by_rh' => $byRh]);

            return $issued;
        });

        Log::info('worker_access.link_issued', ['link_id' => $link->id, 'employee_id' => $person->id, 'delivered_by_rh' => $byRh]);

        if ($byRh) {
            return new InvitationOutcome(InvitationOutcome::WITHOUT_EMAIL, $url, $link->code());
        }

        // Sent now, never queued: the plain token must not reach the queue. A link whose invitation did not go out never
        // arrived: it is revoked, so nobody counts the person as invited and a retry or the next batch sends a new one.
        $reference = new InvitationReference(InvitationReference::WORKER_ACCESS_LINK, $link->id, InvitationReference::WORKER_ACCESS, $link->id);

        try {
            Notification::routes($routes)->notify(new WorkerInvitation($url, $person->name, $this->companies->current(), $reference, $link->code()));
        } catch (Throwable $failure) {
            $link->forceFill(['revoked_at' => CarbonImmutable::now()])->save();
            Log::info('worker_access.link_revoked_unsent', ['link_id' => $link->id, 'employee_id' => $person->id]);

            throw $failure;
        }

        return new InvitationOutcome(InvitationOutcome::SENT);
    }

    /**
     * The channels that reach the person; none when only RH can deliver the link. A hire still incomplete (PortalPeople) is not
     * on the Roster, which alone holds the mobile: they are reached by mail. A WhatsApp holds one message of the quota (released
     * at night if the link is never sent).
     *
     * @return array<string, string>
     */
    private function routes(PortalPerson $person): array
    {
        $mobile = $this->roster->find($person->id)?->mobile;
        $routes = $this->channels->route($person->email, $mobile, config()->boolean('whatsapp.templates.worker_invite_v2'));

        if (isset($routes['whatsapp']) && ! $this->whatsApp->tryReserve(1)) {
            $routes = $this->channels->route($person->email, $mobile, false);
        }

        // The mail is essential: it goes even when no channel of the company reaches the person.
        return $routes === [] && $person->email !== null ? ['mail' => $person->email] : $routes;
    }
}
