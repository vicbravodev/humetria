<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Jobs;

use App\Modules\Attendance\Enums\OvertimeStatus;
use App\Modules\Attendance\Events\OvertimeAnswerSent;
use App\Modules\Attendance\Models\OvertimeDay;
use App\Modules\Attendance\Notifications\OvertimeAnswered;
use App\Modules\Attendance\Support\OvertimeRules;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Tells a person that RH reviewed their overtime (criterio 2.10) when some day was left not authorized: by push (Notifications
 * hears OvertimeAnswerSent), by email and, when the company reaches them there, by WhatsApp, a notice with no detail whose
 * button opens their week (where the state and RH's reason are). It waits five minutes and a person has one waiting (the lock is
 * released when it starts), so several requests of RH make one notice. Nothing goes if, when it runs, no day of the person is
 * left not authorized where their base center asks it, to a person who left, or when the company may not use Asistencia. The
 * push and the mail go before the WhatsApp (PortalNotices, decision 1): a retry after a mail hiccup never queues a second one.
 * ponytail: any day still not authorized counts, an older one already told included; keep what was told if that repeats.
 */
final class SendOvertimeAnswer implements ShouldBeUniqueUntilProcessing, ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Seconds the notice waits, so the decisions RH takes in a row become one notice. */
    public const int DELAY = 300; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Seconds a person's waiting notice blocks another one, past its wait: a lost job never mutes the person for good. */
    public int $uniqueFor = 600; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'attendance_overtime_v1';

    /** The person's week, where the state of each day and RH's reason are read. */
    private const string PAGE = 'attendance.device.week.show';

    public function __construct(public readonly string $tenantId, public readonly string $employeeId) {}

    public function uniqueId(): string
    {
        return "{$this->tenantId}:{$this->employeeId}";
    }

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $person = $company->stopped('attendance') ? null : $roster->find($this->employeeId);

        if ($person === null || ! $person->active || ! self::notAuthorized($person->id)) {
            return;
        }

        event(new OvertimeAnswerSent($person->id));

        if ($person->email !== null) {
            Notification::route('mail', $person->email)->notify(new OvertimeAnswered($links->to(self::PAGE), $person->name, $company));
            Log::info('attendance.overtime_answer_mailed', ['employee_id' => $person->id]);
        }

        $notices->send(new PortalNotice(self::TEMPLATE, $person->id, self::PAGE, [$company->tradeName], $person->id));
    }

    /** Whether a day of the person stands not authorized now, where their base center asks to authorize. */
    private static function notAuthorized(string $employeeId): bool
    {
        return OvertimeRules::requiring([$employeeId]) !== []
            && OvertimeDay::query()->where('employee_id', $employeeId)->where('status', OvertimeStatus::NotAuthorized)->exists();
    }
}
