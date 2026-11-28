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
 * Once a vacancy closes, queues the closing email to each candidate still in its process (never a rejected, withdrawn or
 * hired one). It only hands out the emails, each a job of its own with its retries: run again, it would send them twice,
 * so it runs once.
 */
final class NotifyClosedApplications implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $tenantId, public readonly string $vacancyId) {}

    public function handle(Companies $companies): void
    {
        $company = $companies->enter($this->tenantId);
        $vacancy = Vacancy::query()->find($this->vacancyId);

        if ($vacancy === null) {
            return;
        }

        $candidates = Candidate::query()->whereNull('blocked_at')
            ->whereIn('id', Application::query()->select('candidate_id')->where('vacancy_id', $vacancy->id)->where('disposition', Disposition::Active))
            ->get(['id', 'name', 'email']);

        foreach ($candidates as $candidate) {
            Notification::route('mail', $candidate->email)->notify(new VacancyClosed($company, $candidate->name, $vacancy->title));
        }
    }
}
