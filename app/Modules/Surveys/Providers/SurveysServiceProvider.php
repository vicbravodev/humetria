<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Providers;

use App\Modules\Messaging\Contracts\InvitationLinks;
use App\Modules\Messaging\Events\WhatsAppMessageFailed;
use App\Modules\Organization\Events\EmployeeDeactivated;
use App\Modules\Surveys\Contracts\SurveysStanding;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Listeners\CancelOnDeactivation;
use App\Modules\Surveys\Listeners\FallBackToMail;
use App\Modules\Surveys\Support\SurveyInvitationLinks;
use App\Modules\Surveys\Support\SurveysStandingReader;
use App\Modules\Surveys\Support\SurveysWorkerSection;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Encuestas (custom surveys). Its panel routes live in routes/surveys.php, required from the company group in
 * routes/company.php; what the person answers (personal link, open link and tablet) in routes/surveys-respond.php, required
 * from routes/web.php.
 */
final class SurveysServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SurveysStanding::class, SurveysStandingReader::class);
        $this->app->tag([SurveysWorkerSection::class], 'worker.sections');

        // One per mode: each is its own invitation type in Messaging, with its own template.
        foreach (SurveyMode::cases() as $mode) {
            $this->app->bind("surveys.invitation-links.{$mode->value}", fn (): SurveyInvitationLinks => $this->app->make(SurveyInvitationLinks::class, ['mode' => $mode]));
        }
        $this->app->tag(array_map(fn (SurveyMode $mode): string => "surveys.invitation-links.{$mode->value}", SurveyMode::cases()), InvitationLinks::TAG);
    }

    public function boot(): void
    {
        Event::listen(EmployeeDeactivated::class, CancelOnDeactivation::class);
        Event::listen(WhatsAppMessageFailed::class, FallBackToMail::class);

        // One open link serves a whole plant, often on one Wi-Fi: generous per link and per address, so everyone answers at once
        // and nobody tries links in bulk. The link is hashed: a key never holds it.
        $link = function (Request $request): string {
            $token = $request->route('publicToken');

            return 'surveys:'.hash('sha256', is_string($token) ? $token : '');
        };
        RateLimiter::for('surveys-views', fn (Request $request): array => [
            Limit::perMinute(600)->by('views:'.$link($request)),
            Limit::perMinute(300)->by('surveys-views-address:'.$request->ip()),
        ]);
        RateLimiter::for('surveys-answers', fn (Request $request): array => [
            Limit::perMinute(300)->by('answers:'.$link($request)),
            Limit::perMinute(120)->by('surveys-answers-address:'.$request->ip()),
        ]);

        // A personal link is one person's: tight per link, still generous per address (a plant on one Wi-Fi, each with theirs).
        $personal = function (Request $request): string {
            $token = $request->route('token');

            return 'surveys-personal:'.hash('sha256', is_string($token) ? $token : '');
        };
        RateLimiter::for('surveys-personal-views', fn (Request $request): array => [
            Limit::perMinute(30)->by('views:'.$personal($request)),
            Limit::perMinute(300)->by('surveys-personal-views-address:'.$request->ip()),
        ]);
        RateLimiter::for('surveys-personal-answers', fn (Request $request): array => [
            Limit::perMinute(10)->by('answers:'.$personal($request)),
            Limit::perMinute(120)->by('surveys-personal-answers-address:'.$request->ip()),
        ]);

        // A tablet is one person at a time, each opening and sending once: per address, which is the tablet's.
        RateLimiter::for('surveys-kiosk', fn (Request $request): Limit => Limit::perMinute(120)->by('surveys-kiosk-address:'.$request->ip()));
    }
}
