<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Providers;

use App\Contracts\PendingWork;
use App\Modules\Messaging\Contracts\InvitationLinks;
use App\Modules\Organization\Events\EmployeeDeactivated;
use App\Modules\Organization\Events\EmployeeReactivated;
use App\Modules\Recruitment\Contracts\CandidateStatusCodes;
use App\Modules\Recruitment\Contracts\HiredFiles;
use App\Modules\Recruitment\Contracts\HiredOffers;
use App\Modules\Recruitment\Contracts\RecruitmentStanding;
use App\Modules\Recruitment\Listeners\TrackEmployment;
use App\Modules\Recruitment\Support\AddressKey;
use App\Modules\Recruitment\Support\CandidateNoticeLinks;
use App\Modules\Recruitment\Support\EloquentCandidateStatusCodes;
use App\Modules\Recruitment\Support\EloquentHiredFiles;
use App\Modules\Recruitment\Support\EloquentHiredOffers;
use App\Modules\Recruitment\Support\EloquentRecruitmentStanding;
use App\Modules\Recruitment\Support\GoogleJobIndex;
use App\Modules\Recruitment\Support\HiringWorkerSection;
use App\Modules\Recruitment\Support\InternalVacanciesWorkerSection;
use App\Modules\Recruitment\Support\JobIndex;
use App\Modules\Recruitment\Support\NullJobIndex;
use App\Modules\Recruitment\Support\RecruitmentPendingWork;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Reclutamiento. Its contracts are bound here, with «Contratación» in the person's start, what waits for approval in
 * Pendientes, Google's Indexing API and the limits of the public careers pages.
 */
final class RecruitmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RecruitmentStanding::class, EloquentRecruitmentStanding::class);
        // What Onboarding reads of a hire: the accepted offer for the contract, the CV for the file.
        $this->app->bind(HiredOffers::class, EloquentHiredOffers::class);
        $this->app->bind(HiredFiles::class, EloquentHiredFiles::class);
        $this->app->tag([HiringWorkerSection::class, InternalVacanciesWorkerSection::class], 'worker.sections');
        $this->app->tag([RecruitmentPendingWork::class], PendingWork::TAG);
        // The WhatsApp of a notice to a candidate, read by Messaging when it runs; its button's code, served by WorkerAccess (H21).
        $this->app->tag([CandidateNoticeLinks::class], InvitationLinks::TAG);
        $this->app->bind(CandidateStatusCodes::class, EloquentCandidateStatusCodes::class);
        // Read when resolved, not at boot: without a service account in the configuration nothing goes to Google.
        $this->app->bind(JobIndex::class, fn (): JobIndex => GoogleJobIndex::fromCredentials(config('recruitment.google_indexing.credentials_json')) ?? new NullJobIndex);
    }

    public function boot(): void
    {
        Event::listen([EmployeeDeactivated::class, EmployeeReactivated::class], TrackEmployment::class);

        RateLimiter::for('careers-view', fn (Request $request): Limit => Limit::perHour(config()->integer('recruitment.rate_limits.views_per_hour'))->by(AddressKey::for($request)));
        // An hour and a day per address: the day's key has its own prefix, or the two limits would share one counter.
        RateLimiter::for('careers-apply', fn (Request $request): array => [
            Limit::perHour(config()->integer('recruitment.rate_limits.applications_per_hour'))->by(AddressKey::for($request)),
            Limit::perDay(config()->integer('recruitment.rate_limits.applications_per_day'))->by('day:'.AddressKey::for($request)),
        ]);
        // The candidate's personal link: per address and per link (only its hash names the counter).
        RateLimiter::for('careers-link', fn (Request $request): array => [
            Limit::perMinute(30)->by('link:'.AddressKey::for($request)),
            Limit::perMinute(10)->by('link-token:'.hash('sha256', is_string($token = $request->route('token')) ? $token : '')),
        ]);
        // The AI of support, per person: each press is a call to the provider, paid by the company's budget of tokens.
        RateLimiter::for('recruitment-ai', fn (Request $request): Limit => Limit::perHour(config()->integer('recruitment.rate_limits.ai_per_hour'))->by('recruitment-ai:'.($request->user()->id ?? AddressKey::for($request))));
        // Asking for a new link: per address and per email, whatever the address.
        RateLimiter::for('careers-link-request', function (Request $request): array {
            $email = $request->input('email');

            return [
                Limit::perHour(config()->integer('recruitment.rate_limits.link_requests_per_hour'))->by('link-request:'.AddressKey::for($request)),
                ...(is_string($email) ? [Limit::perHour(config()->integer('recruitment.rate_limits.link_requests_per_email_per_hour'))->by('link-request-email:'.hash('sha256', mb_strtolower(trim($email))))] : []),
            ];
        });
    }
}
