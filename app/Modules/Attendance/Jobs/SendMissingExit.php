<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Jobs;

use App\Modules\Attendance\Models\MissingExitNotice;
use App\Modules\Attendance\Notifications\MissingExit;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Tells a person that a day of theirs was left with no exit, by email and, when the company reaches them there, by WhatsApp: the
 * day, and their week, where they ask for the correction if they did leave. Only ids travel in the job. Nothing goes to a person
 * who left or has no channel, or when the company may not use Asistencia. The mail goes first and then the WhatsApp
 * (PortalNotices, decision 1): a retry after a mail hiccup never queues a second one.
 */
final class SendMissingExit implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'attendance_missing_exit_v1';

    /** The person's week, where the correction is asked for. */
    private const string PAGE = 'attendance.device.week.show';

    public function __construct(public readonly string $tenantId, public readonly string $noticeId) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $claim = Str::isUuid($this->noticeId) ? MissingExitNotice::query()->find($this->noticeId, ['id', 'employee_id', 'date']) : null;
        $person = $company->stopped('attendance') || $claim === null ? null : $roster->find($claim->employee_id);

        if ($claim === null || $person === null || ! $person->active) {
            return;
        }

        $day = PortalNotice::day($claim->date);
        if ($person->email !== null) {
            Notification::route('mail', $person->email)->notify(new MissingExit($links->to(self::PAGE), $person->name, $company, $day));
            Log::info('attendance.missing_exit_mailed', ['notice_id' => $claim->id]);
        }

        $notices->send(new PortalNotice(self::TEMPLATE, $person->id, self::PAGE, [$day, $company->tradeName], $claim->id));
    }
}
