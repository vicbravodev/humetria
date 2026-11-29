<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Support\SendingStop;
use App\Modules\Surveys\Support\SurveyClock;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Opens, in every company, the scheduled applications whose first day came in Mexico and whose last is not over, and queues
 * the links of those by roster. Run every hour.
 */
final readonly class OpenDueApplications
{
    public function __construct(private Companies $companies, private QueueInvitations $queueInvitations, private SendingStop $stop) {}

    /** @return int how many were opened */
    public function handle(): int
    {
        $due = Application::query()->withoutGlobalScopes()
            ->where('status', ApplicationStatus::Scheduled)
            ->where('opens_on', '<=', SurveyClock::today()->toDateString())
            // One whose last day is over too (the scheduler was down) never opens: the close of the hour takes it.
            ->where('closes_on', '>=', SurveyClock::today()->toDateString())
            ->get(['id', 'tenant_id']);

        $opened = 0;
        foreach ($due as $application) {
            try {
                Context::scope(function () use ($application, &$opened): void {
                    $this->companies->enter($application->tenant_id);
                    // A blocked company, or one without the module, opens nothing and holds no mail; the next hour asks again.
                    $stopped = $this->stop->reason();
                    if ($stopped !== null) {
                        Log::info('surveys.application_open_skipped', ['application_id' => $application->id, 'reason' => $stopped]);

                        return;
                    }
                    $opened += $this->open($application->id);
                }, ['user_id' => null]);
            } catch (Throwable $failure) {
                // One company's failure never keeps the others closed; the next hour tries it again.
                report($failure);
            }
        }

        return $opened;
    }

    /** 1 when it opened it; 0 when, under the lock, it was not scheduled any more (closed by hand meanwhile). */
    private function open(string $id): int
    {
        return DB::transaction(function () use ($id): int {
            $locked = Application::query()->lockForUpdate()->findOrFail($id);
            if ($locked->status !== ApplicationStatus::Scheduled) {
                return 0;
            }

            $locked->update(['status' => ApplicationStatus::Open]);
            Log::info('surveys.application_opened', ['survey_id' => $locked->survey_id, 'application_id' => $locked->id]);
            if ($locked->entry === EntryChannel::Roster) {
                // Its day is its day: when the mail does not fit, it opens anyway and a reminder reaches them once there is room.
                $this->queueInvitations->handle($locked, mustFit: false);
            }

            return 1;
        });
    }
}
