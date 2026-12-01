<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Jobs;

use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Notifications\WeekToConfirm;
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
 * Tells a person that a week of theirs is ready to confirm (criterio 5.2), by email and, when the company reaches them there, by
 * WhatsApp: no detail, and their week. Only ids travel in the job. Nothing goes for a week answered since, to a person who left
 * or has no channel, or when the company may not use Asistencia. The mail goes first and then the WhatsApp (PortalNotices,
 * decision 1): a retry after a mail hiccup never queues a second one.
 */
final class SendWeekToConfirm implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'attendance_week_to_confirm_v1';

    /** The person's week, where it is confirmed. */
    private const string PAGE = 'attendance.device.week.show';

    public function __construct(public readonly string $tenantId, public readonly string $confirmationId) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $week = Str::isUuid($this->confirmationId) ? WeeklyConfirmation::query()->where('status', WeekStatus::Pending)->find($this->confirmationId, ['id', 'employee_id']) : null;
        $person = $company->stopped('attendance') || $week === null ? null : $roster->find($week->employee_id);

        if ($week === null || $person === null || ! $person->active) {
            return;
        }

        if ($person->email !== null) {
            Notification::route('mail', $person->email)->notify(new WeekToConfirm($links->to(self::PAGE), $person->name, $company));
            Log::info('attendance.week_to_confirm_mailed', ['confirmation_id' => $week->id]);
        }

        $notices->send(new PortalNotice(self::TEMPLATE, $person->id, self::PAGE, [$company->tradeName], $week->id));
    }
}
