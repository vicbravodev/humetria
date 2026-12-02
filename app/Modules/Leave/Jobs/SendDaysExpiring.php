<?php

declare(strict_types=1);

namespace App\Modules\Leave\Jobs;

use App\Modules\Leave\Actions\WarnExpiringExtraDays;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Notifications\DaysExpiring as DaysExpiringMail;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Warns the person, once, of the extra days of a period about to expire (by mail and, when the company reaches them there, by
 * WhatsApp), with what is left of them when it runs. Nothing to who left or a period that is gone. The mail goes first and then
 * the WhatsApp (PortalNotices, decision 1): a retry after a mail hiccup never queues a second one.
 */
final class SendDaysExpiring implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'leave_days_expiring_v1';

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3;

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300];

    public function __construct(public readonly string $tenantId, public readonly string $entitlementId) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $period = LeaveEntitlement::query()->find($this->entitlementId);
        $person = $period === null ? null : $roster->find($period->employee_id);

        if ($period === null || $person === null || ! $person->active) {
            return;
        }

        $days = WarnExpiringExtraDays::extraLeft($person->id, $period->id);
        $expiresOn = $period->extra_expires_on;

        if ($days === 0 || $expiresOn === null) {
            return;
        }

        if ($person->email !== null) {
            Notification::route('mail', $person->email)->notify(new DaysExpiringMail($links->to('portal.vacations.show'), $company, $person->name, $days, $expiresOn));
        }

        $notices->send(new PortalNotice(self::TEMPLATE, $person->id, 'portal.vacations.show', [(string) $days, $company->tradeName, PortalNotice::day($expiresOn)], $period->id));
    }
}
