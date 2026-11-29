<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Jobs;

use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Notifications\AddedToProcess;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Sends a person RH added by hand the company's privacy notice, with their personal link (issued here, as for an
 * application, so no token waits in the queue), and records what reached them: the process under that notice version and,
 * when an AI helps in the vacancy, its notice. Only then may the AI assess them (Candidate::aiAllowed); one who already
 * opposed stays opposed.
 */
final class SendPrivacyNotice implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $applicationId) {}

    public function handle(Companies $companies, CandidateLinks $links): void
    {
        $company = $companies->enter($this->tenantId);
        $application = Application::query()->find($this->applicationId);
        $candidate = $application === null ? null : Candidate::query()->whereNull('blocked_at')->whereNotNull('email')->find($application->candidate_id);
        $vacancy = $application === null ? null : Vacancy::query()->find($application->vacancy_id);
        $setting = RecruitmentSetting::query()->first();

        if ($candidate === null || $vacancy === null || $setting === null) {
            return;
        }

        $usesAi = $vacancy->ai_enabled && $setting->ai_enabled;
        $opposed = $candidate->opposesAi();

        Notification::route('mail', $candidate->email)->notify(new AddedToProcess(
            $company, $candidate->name, $vacancy->title, $setting->privacy_notice, $setting->privacy_notice_version, $usesAi && ! $opposed, $links->issue($candidate),
        ));

        $now = now();
        $record = fn (ConsentPurpose $purpose): CandidateConsent => CandidateConsent::query()->create([
            'tenant_id' => $this->tenantId, 'candidate_id' => $candidate->id, 'purpose' => $purpose,
            'notice_version' => $setting->privacy_notice_version, 'given_at' => $now, 'revoked_at' => null,
        ]);
        $record(ConsentPurpose::Process);

        if ($usesAi && ! $opposed) {
            $record(ConsentPurpose::AiAssessmentNotice);
        }

        Log::info('recruitment.privacy_notice_sent', ['application_id' => $application->id, 'notice_version' => $setting->privacy_notice_version, 'ai' => $usesAi && ! $opposed]);
    }
}
