<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Jobs;

use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Notifications\CorrectionAnswered;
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
 * Tells a person that RH answered their request to correct their record, by email and, when the company reaches them there, by
 * WhatsApp: by WhatsApp a notice with no detail whose button opens their week (where the answer and RH's note are), by email the
 * same and the address of their week. Only ids travel in the job. Nothing goes while the request is pending, to a person who left
 * or has no channel, or when the company may not use Asistencia. The mail goes first and then the WhatsApp (PortalNotices,
 * decision 1): a retry after a mail hiccup never queues a second one.
 */
final class SendCorrectionAnswer implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'attendance_correction_v1';

    /** The person's week, where the answer is read. */
    private const string PAGE = 'attendance.device.week.show';

    public function __construct(public readonly string $tenantId, public readonly string $requestId) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        // An id that is not one of a request (the event travels ids only) finds nothing, as one deleted since would.
        $request = Str::isUuid($this->requestId) ? CorrectionRequest::query()->find($this->requestId, ['id', 'employee_id', 'status']) : null;
        $person = $company->stopped('attendance') || $request === null || $request->status === CorrectionStatus::Pending ? null : $roster->find($request->employee_id);

        if ($request === null || $person === null || ! $person->active) {
            return;
        }

        if ($person->email !== null) {
            Notification::route('mail', $person->email)->notify(new CorrectionAnswered($links->to(self::PAGE), $person->name, $company));
            Log::info('attendance.correction_answer_mailed', ['request_id' => $request->id]);
        }

        $notices->send(new PortalNotice(self::TEMPLATE, $person->id, self::PAGE, [$company->tradeName], $request->id));
    }
}
