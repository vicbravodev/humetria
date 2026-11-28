<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Notifications\VacancyClosed;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells one candidate still in the process that the vacancy closed, inside their company (so the email counts for it).
 * Read again when it runs: one withdrawn meanwhile, or blocked, gets nothing.
 */
final class SendVacancyClosed implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300];

    public function __construct(public readonly string $tenantId, public readonly string $applicationId) {}

    public function handle(Companies $companies): void
    {
        $company = $companies->enter($this->tenantId);
        $application = Application::query()->where('disposition', Disposition::Active)->find($this->applicationId);
        $candidate = $application === null ? null : Candidate::query()->whereNull('blocked_at')->whereNotNull('email')->find($application->candidate_id);
        $vacancy = $application === null ? null : Vacancy::query()->find($application->vacancy_id);

        if ($candidate === null || $vacancy === null) {
            return;
        }

        Notification::route('mail', $candidate->email)->notify(new VacancyClosed($company, $candidate->name, $vacancy->title));
    }
}
