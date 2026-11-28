<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Once a vacancy closes, hands out the closing email to each application still in its process (never a rejected,
 * withdrawn or hired one): one SendVacancyClosed each, with its own retries. Run again it would send them twice, so it
 * runs once.
 */
final class NotifyClosedApplications implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $tenantId, public readonly string $vacancyId) {}

    public function handle(Companies $companies): void
    {
        $companies->enter($this->tenantId);

        foreach (Application::query()->where('vacancy_id', $this->vacancyId)->where('disposition', Disposition::Active)->get(['id']) as $application) {
            SendVacancyClosed::dispatch($this->tenantId, $application->id);
        }
    }
}
