<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Jobs;

use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Notifications\FirstDayReminder;
use App\Modules\Onboarding\Support\FirstDay;
use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Reminds the person of their first day, the business day before it, by email and, when the company reaches them there, by
 * WhatsApp (criterio C-18). Queued by the daily task (RemindNewcomers). The file and the day are read again when it runs: a
 * cancelled file, a day no longer ahead or someone who left get nothing. The mail goes first and then the WhatsApp.
 */
final class SendFirstDayReminder implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'first_day_reminder_v1';

    public function __construct(public readonly string $tenantId, public readonly string $fileId) {}

    public function handle(Companies $companies, Newcomers $people, FirstDay $firstDay, PortalNotices $notices): void
    {
        $company = $companies->enter($this->tenantId);
        $file = OnboardingFile::query()->where('status', '!=', FileStatus::Cancelled)->find($this->fileId);
        $person = $file === null ? null : $people->find($file->employee_id);
        $first = $person === null ? null : $firstDay->of($person->id, $person);

        if ($person === null || ! $person->active || $first === null || $first['startsOn'] === null || $first['started']) {
            return;
        }

        $day = PortalNotice::day(CarbonImmutable::parse($first['startsOn']));

        if ($person->email !== null) {
            Notification::route('mail', $person->email)->notify(new FirstDayReminder($company, $person->name, $day, route('portal.onboarding.show', $company->slug)));
        }

        $notices->send(new PortalNotice(self::TEMPLATE, $person->id, 'portal.onboarding.show', [$company->tradeName, $day], $this->fileId));
    }
}
