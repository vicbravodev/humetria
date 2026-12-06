<?php

declare(strict_types=1);

namespace App\Modules\Leave\Jobs;

use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Leave\Notifications\StatementReady;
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
 * Tells a person that their annual statement waits for their confirmation, by mail and, when the company reaches them there, by
 * WhatsApp (whose button opens their vacations, where it is listed). The statement is read again when it runs: nothing to who
 * left, nor of one already confirmed or gone.
 */
final class SendStatementReady implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'leave_statement_ready_v1';

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3;

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300];

    public function __construct(public readonly string $tenantId, public readonly string $statementId) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $statement = LeaveStatement::query()->whereNull('acknowledged_at')->find($this->statementId);
        $person = $statement === null ? null : $roster->find($statement->employee_id);

        if ($statement === null || $person === null || ! $person->active) {
            return;
        }

        if ($person->email !== null) {
            $url = $links->to('portal.vacations.statements.show', ['statement' => $statement->id]);
            Notification::route('mail', $person->email)->notify(new StatementReady($url, $company, $person->name));
        }

        $notices->send(new PortalNotice(self::TEMPLATE, $person->id, 'portal.vacations.show', [$company->tradeName], $statement->id));
    }
}
