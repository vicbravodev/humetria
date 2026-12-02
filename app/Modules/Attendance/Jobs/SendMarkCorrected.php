<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Jobs;

use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Notifications\MarkCorrectedNotice;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Timezones;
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
 * Tells a person that RH corrected a mark of theirs on its own (no request first), by email and, when the company reaches them
 * there, by WhatsApp: the day of the mark, in the zone of their center, and their week, where the correction and RH's note are.
 * Never the time, the note or who. Only ids travel in the job. Nothing goes for a mark that is no correction, to a person who
 * left or has no channel, or when the company may not use Asistencia. The mail goes first and then the WhatsApp (PortalNotices,
 * decision 1): a retry after a mail hiccup never queues a second one.
 */
final class SendMarkCorrected implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'attendance_mark_corrected_v1';

    /** The person's week, where the correction is read. */
    private const string PAGE = 'attendance.device.week.show';

    /** @param  string  $markId  the correction */
    public function __construct(public readonly string $tenantId, public readonly string $markId) {}

    public function handle(Companies $companies, Roster $roster, Timezones $timezones, WorkerLinks $links, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $correction = Str::isUuid($this->markId) ? AttendanceMark::query()->whereNotNull('corrects_mark_id')->find($this->markId, ['id', 'employee_id', 'corrects_mark_id', 'marked_at']) : null;
        // The day of the mark it corrects: a void has no time of its own.
        $at = $correction === null ? null : AttendanceMark::query()->find($correction->corrects_mark_id, ['id', 'marked_at'])->marked_at ?? $correction->marked_at;
        $person = $company->stopped('attendance') || $correction === null ? null : $roster->find($correction->employee_id);

        if ($correction === null || $person === null || ! $person->active || $at === null) {
            return;
        }

        $day = PortalNotice::day($at->setTimezone($timezones->forCenter($person->workCenterId)));
        if ($person->email !== null) {
            Notification::route('mail', $person->email)->notify(new MarkCorrectedNotice($links->to(self::PAGE), $person->name, $company, $day));
            Log::info('attendance.mark_correction_mailed', ['mark_id' => $correction->id]);
        }

        $notices->send(new PortalNotice(self::TEMPLATE, $person->id, self::PAGE, [$company->tradeName, $day], $correction->id));
    }
}
