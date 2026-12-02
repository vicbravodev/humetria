<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Notifications\StageChanged;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Recruitment\Support\CandidateWhatsApp;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the candidate their application moved, when the stage says so, with their personal link. Only while it is still
 * in the process: one that was rejected or withdrawn meanwhile gets nothing. The link is issued here (a new one voids the
 * one of the email before), so no token waits in the queue.
 */
final class SendStageChanged implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $applicationId) {}

    public function handle(Companies $companies, CandidateLinks $links, CandidateWhatsApp $whatsApp): void
    {
        $company = $companies->enter($this->tenantId);
        $application = Application::query()->where('disposition', Disposition::Active)->find($this->applicationId);
        $candidate = $application === null ? null : Candidate::query()->whereNull('blocked_at')->whereNotNull('email')->find($application->candidate_id);
        $vacancy = $application === null ? null : Vacancy::query()->find($application->vacancy_id);

        if ($candidate === null || $vacancy === null) {
            return;
        }

        Notification::route('mail', $candidate->email)->notify(new StageChanged(
            $company, CandidateEmail::template(EmailTemplate::StageChanged), ['candidato' => $candidate->name, 'vacante' => $vacancy->title, 'empresa' => $company->tradeName], $links->issue($candidate),
        ));
        $whatsApp->send($candidate, 'application_update_v1', [$vacancy->title, $company->tradeName]);
    }
}
