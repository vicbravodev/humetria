<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Notifications\ApplicationReceived as ApplicationReceivedMail;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Recruitment\Support\RecruitmentDefaults;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the candidate, by email and in the company's words, that their application arrived, with their personal link.
 * Everything is read again when it runs: the name is the one the company keeps, never the one a later form typed. The link
 * is issued here, not when applying, so no token waits in the queue; a retry issues another and voids the one before.
 */
final class ApplicationReceived implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $applicationId) {}

    public function handle(Companies $companies, CandidateLinks $links): void
    {
        $company = $companies->enter($this->tenantId);
        $application = Application::query()->find($this->applicationId);
        $candidate = $application === null ? null : Candidate::query()->whereNotNull('email')->find($application->candidate_id);
        $vacancy = $application === null ? null : Vacancy::query()->find($application->vacancy_id);

        if ($candidate === null || $vacancy === null) {
            return;
        }

        $template = RecruitmentSetting::query()->first()?->email_templates[EmailTemplate::Received->value] ?? RecruitmentDefaults::emailTemplates()[EmailTemplate::Received->value];

        Notification::route('mail', $candidate->email)->notify(new ApplicationReceivedMail(
            $company, $template['subject'], $template['body'], ['candidato' => $candidate->name, 'vacante' => $vacancy->title, 'empresa' => $company->tradeName], $links->issue($candidate),
        ));
    }
}
