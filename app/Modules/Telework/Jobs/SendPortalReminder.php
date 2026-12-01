<?php

declare(strict_types=1);

namespace App\Modules\Telework\Jobs;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Telework\Enums\TeleworkerStatus;
use App\Modules\Telework\Models\Acknowledgement;
use App\Modules\Telework\Models\TeleworkDocument;
use App\Modules\Telework\Models\Teleworker;
use App\Modules\Telework\Notifications\DocumentsToConfirm;
use App\Modules\Telework\Notifications\PortalReminder;
use App\Modules\Telework\Support\OpenedPortal;
use App\Modules\Telework\Support\PortalPending;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells a person what is waiting for them. An employee, by email and, when the company reaches them there, by WhatsApp: by
 * WhatsApp a notice with no detail whose button opens their telework section, by email everything pending in their portal with
 * the address of that section (no credential: they enter first). A Comisión member (an account, not the portal) always gets the
 * email of the documents to confirm and the link to the documents page. Only ids travel in the job. The email lists everything
 * pending when it runs, and a person has at most one waiting (the lock is released when it starts, so an item that arrives while
 * it runs queues the next). Nothing is sent when they have nothing pending any more. The mail goes first and then the WhatsApp
 * (PortalNotices, decision 1): a retry after a mail hiccup never queues a second one. One queued `mail: false` (the month's mail
 * quota ran out) sends only the WhatsApp, and waits apart (`:nomail`), so it never keeps out a later one with mail.
 */
final class SendPortalReminder implements ShouldBeUniqueUntilProcessing, ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Seconds the email waits, so a burst of requests (several documents, a new hire) becomes one email. */
    public const int DELAY = 120; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Seconds a person's waiting request blocks another one: the one waiting lists everything pending when it runs. */
    public int $uniqueFor = 600; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'telework_reminder_v1';

    public function __construct(public readonly string $tenantId, public readonly ?string $employeeId, public readonly ?int $userId, public readonly bool $mail = true) {}

    /** Queues the reminder of an employee, waiting so a burst of pending items becomes one email. */
    public static function remind(string $tenantId, string $employeeId): void
    {
        self::dispatch($tenantId, $employeeId, null)->delay(self::DELAY);
    }

    public function uniqueId(): string
    {
        return "{$this->tenantId}:".($this->employeeId ?? "user-{$this->userId}").($this->mail ? '' : ':nomail');
    }

    public function handle(Companies $companies, Roster $roster, Members $members, WorkerLinks $links, PortalPending $portal, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);

        if ($company->stopped('nom037')) {
            return;
        }

        if ($this->employeeId !== null) {
            $person = $roster->find($this->employeeId);

            if ($person !== null && $person->active) {
                $teleworker = Teleworker::query()->where('employee_id', $person->id)->where('status', '!=', TeleworkerStatus::Ended)->first(['id']);
                $pending = $portal->for(new OpenedPortal($company->id, $person->id, $teleworker?->id, $company->tradeName, $person->name));

                if ($pending->checklists !== [] || $pending->documents !== [] || $pending->equipment !== [] || $pending->photos !== [] || $pending->visits !== []) {
                    if ($this->mail && $person->email !== null) {
                        Notification::route('mail', $person->email)->notify(new PortalReminder($links->to('portal.telework.show'), $person->name, $company, $pending));
                    }

                    $notices->send(new PortalNotice(self::TEMPLATE, $person->id, 'portal.telework.show', [$company->tradeName], $person->id));
                }
            }

            return;
        }

        $titles = $this->pendingTitles();
        $member = $this->userId === null || $titles === [] ? null : $members->find($this->userId);

        if ($member !== null) {
            Notification::route('mail', $member->email)->notify(new DocumentsToConfirm(route('tenant.telework.documents.index', $company->slug), $member->name, $company, $titles));
        }
    }

    /**
     * The versions in force the Comisión member still has to confirm: what their email lists.
     *
     * @return list<string>
     */
    private function pendingTitles(): array
    {
        $pending = Acknowledgement::query()->whereNull('acknowledged_at')
            ->where('user_id', $this->userId)
            ->select('document_id');

        return array_values(TeleworkDocument::query()->inForce()->whereIn('id', $pending)->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (TeleworkDocument $document): string => "{$document->kind->label()} · versión {$document->version}")->all());
    }
}
