<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Notifications\ApplicationRejected;
use App\Modules\Recruitment\Support\CandidateEmail;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Recruitment\Support\CandidateWhatsApp;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the candidate, once the company's delay passed, that it goes on with other people, with their personal link. It
 * carries the moment of the rejection it is for: if RH returned the application to the process meanwhile, or rejected it
 * again (another email waits for that one), nothing leaves.
 */
final class SendRejection implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $applicationId, public readonly string $rejectedAt) {}

    public function handle(Companies $companies, CandidateLinks $links, CandidateWhatsApp $whatsApp): void
    {
        $company = $companies->enter($this->tenantId);
        $application = Application::query()->where('disposition', Disposition::Rejected)->find($this->applicationId);

        if ($application?->disposed_at === null || ! $application->disposed_at->equalTo(CarbonImmutable::parse($this->rejectedAt))) {
            return;
        }

        $candidate = Candidate::query()->whereNull('blocked_at')->whereNotNull('email')->find($application->candidate_id);
        $vacancy = Vacancy::query()->find($application->vacancy_id);

        if ($candidate === null || $vacancy === null) {
            return;
        }

        Notification::route('mail', $candidate->email)->notify(new ApplicationRejected(
            $company, CandidateEmail::template(EmailTemplate::Rejected), ['candidato' => $candidate->name, 'vacante' => $vacancy->title, 'empresa' => $company->tradeName], $links->issue($candidate),
        ));
        // Its WhatsApp never says it is a rejection: only that there is news.
        $whatsApp->send($candidate, 'application_update_v1', [$vacancy->title, $company->tradeName]);
    }
}
