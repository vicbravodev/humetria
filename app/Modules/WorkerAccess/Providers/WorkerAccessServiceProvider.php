<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Providers;

use App\Modules\Messaging\Contracts\InvitationLinks;
use App\Modules\Messaging\Events\WhatsAppMessageFailed;
use App\Modules\Organization\Events\EmployeeDeactivated;
use App\Modules\WorkerAccess\Contracts\AppPhoneSignatures;
use App\Modules\WorkerAccess\Contracts\DeviceKeys;
use App\Modules\WorkerAccess\Contracts\DeviceKeySignatures;
use App\Modules\WorkerAccess\Contracts\NoticeMutes;
use App\Modules\WorkerAccess\Contracts\PortalFrame;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Contracts\WorkerAccessActivity;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use App\Modules\WorkerAccess\Contracts\WorkerBadges;
use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use App\Modules\WorkerAccess\Contracts\WorkerInvitations;
use App\Modules\WorkerAccess\Contracts\WorkerKeys;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use App\Modules\WorkerAccess\Contracts\WorkerSession;
use App\Modules\WorkerAccess\Contracts\WorkerSignatures;
use App\Modules\WorkerAccess\Contracts\WorkerSignIn;
use App\Modules\WorkerAccess\Http\Middleware\RequireAppSession;
use App\Modules\WorkerAccess\Http\Middleware\RequireAppVersion;
use App\Modules\WorkerAccess\Http\Middleware\RequireNoKey;
use App\Modules\WorkerAccess\Http\Middleware\RequireRecentProof;
use App\Modules\WorkerAccess\Listeners\AnnounceUndeliveredNotice;
use App\Modules\WorkerAccess\Listeners\FallBackToMail;
use App\Modules\WorkerAccess\Listeners\RevokeOnDeactivation;
use App\Modules\WorkerAccess\Support\CeremonyKeys;
use App\Modules\WorkerAccess\Support\CeremonySignatures;
use App\Modules\WorkerAccess\Support\CompanyDeviceKeySignatures;
use App\Modules\WorkerAccess\Support\CompanyPortalFrame;
use App\Modules\WorkerAccess\Support\CompanyWorkerAccessActivity;
use App\Modules\WorkerAccess\Support\CompanyWorkerBadges;
use App\Modules\WorkerAccess\Support\CompanyWorkerCredentials;
use App\Modules\WorkerAccess\Support\EloquentNoticeMutes;
use App\Modules\WorkerAccess\Support\KeyAppPhoneSignatures;
use App\Modules\WorkerAccess\Support\KeySignIn;
use App\Modules\WorkerAccess\Support\LinkInvitations;
use App\Modules\WorkerAccess\Support\OpenSslDeviceKeys;
use App\Modules\WorkerAccess\Support\PortalNoticeLinks;
use App\Modules\WorkerAccess\Support\PortalNoticeSender;
use App\Modules\WorkerAccess\Support\RequestWorkerApp;
use App\Modules\WorkerAccess\Support\RequestWorkerSession;
use App\Modules\WorkerAccess\Support\RouteWorkerLinks;
use App\Modules\WorkerAccess\Support\WorkerInvitationLinks;
use App\Modules\WorkerAccess\Support\WorkerSessionStore;
use Illuminate\Auth\GenericUser;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * WorkerAccess: the identity of the person who works. Its contracts are bound here as they appear.
 */
final class WorkerAccessServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(WorkerSignatures::class, CeremonySignatures::class);
        $this->app->bind(WorkerAccessActivity::class, CompanyWorkerAccessActivity::class);
        $this->app->bind(WorkerKeys::class, CeremonyKeys::class);
        $this->app->bind(DeviceKeySignatures::class, CompanyDeviceKeySignatures::class);
        $this->app->bind(WorkerCredentials::class, CompanyWorkerCredentials::class);
        $this->app->bind(WorkerBadges::class, CompanyWorkerBadges::class);
        $this->app->bind(WorkerSession::class, RequestWorkerSession::class);
        $this->app->bind(WorkerSignIn::class, KeySignIn::class);
        $this->app->bind(PortalFrame::class, CompanyPortalFrame::class);
        $this->app->bind(WorkerApp::class, RequestWorkerApp::class);
        $this->app->bind(AppPhoneSignatures::class, KeyAppPhoneSignatures::class);
        $this->app->bind(DeviceKeys::class, OpenSslDeviceKeys::class);
        $this->app->bind(WorkerLinks::class, RouteWorkerLinks::class);
        $this->app->bind(WorkerInvitations::class, LinkInvitations::class);
        // Scoped: it keeps the company's topics for the request or the job, never across them.
        $this->app->scoped(PortalNoticeSender::class);
        $this->app->bind(PortalNotices::class, fn (Application $app): PortalNoticeSender => $app->make(PortalNoticeSender::class));
        $this->app->bind(NoticeMutes::class, EloquentNoticeMutes::class);
        $this->app->tag([WorkerInvitationLinks::class, PortalNoticeLinks::class], InvitationLinks::TAG);
    }

    public function boot(Router $router): void
    {
        // What is delicate in another module's pages asks for a recent proof by this name, after the person's session.
        $router->aliasMiddleware('worker.proof', RequireRecentProof::class);
        // A confirmation without a signature, in another module's pages, is only for a person with no key in use.
        $router->aliasMiddleware('worker.keyless', RequireNoKey::class);
        // Another module's routes of the app's API (docs/api/): its version, and the session of the phone after the company.
        $router->aliasMiddleware('worker.app.version', RequireAppVersion::class);
        $router->aliasMiddleware('worker.app', RequireAppSession::class);

        // Someone who left the company has no access: their keys, links and sessions stop with the departure.
        Event::listen(EmployeeDeactivated::class, RevokeOnDeactivation::class);

        // A portal invitation whose WhatsApp failed for good goes by mail (rule 9 of the WhatsApp design).
        Event::listen(WhatsAppMessageFailed::class, FallBackToMail::class);
        // A notice of the portal whose WhatsApp failed for good is mailed by the module that sent it.
        Event::listen(WhatsAppMessageFailed::class, AnnounceUndeliveredNotice::class);

        // The `worker` guard (config/auth.php): the person of the session that holds in this request, or nobody.
        Auth::viaRequest('worker-session', function (): ?GenericUser {
            $person = $this->app->make(WorkerSessionStore::class)->current();

            return $person === null ? null : new GenericUser(['id' => $person->employeeId, 'name' => $person->personName]);
        });

        // Entering takes three requests (the page, the options, the signature). Per address 300 a minute, as marking (a shift
        // behind one router); per key 12 a minute, whatever the address. Only the key id's hash names its counter.
        RateLimiter::for('worker-enter', function (Request $request): array {
            $key = $request->input('credential.id');

            return [
                Limit::perMinute(300)->by('worker-enter-ip:'.$request->ip()),
                ...(is_string($key) ? [Limit::perMinute(12)->by('worker-enter-key:'.hash('sha256', $key))] : []),
            ];
        });

        // The app, opening and spending an invitation: per address 30 a minute; per invitation 10, whatever the address. Only
        // the token's hash names its counter. A short code (40 bits) is guessed, not stolen: per address 10 a minute, and the
        // whole platform worker_access.app.code_tries_per_minute, whatever the address.
        RateLimiter::for('worker-api-invitation', function (Request $request): array {
            $token = $request->input('token');

            return [
                Limit::perMinute(30)->by('worker-api-invitation-ip:'.$request->ip()),
                ...(is_string($token) ? [Limit::perMinute(10)->by('worker-api-invitation-token:'.hash('sha256', $token))] : []),
                ...($request->has('code') ? [
                    Limit::perMinute(10)->by('worker-api-invitation-code-ip:'.$request->ip()),
                    Limit::perMinute(config()->integer('worker_access.app.code_tries_per_minute'))->by('worker-api-invitation-code'),
                ] : []),
            ];
        });

        // The app, entering: per address 300 a minute (a shift behind one router); per phone 12, whatever the address. Only the
        // hash of the phone's id names its counter.
        RateLimiter::for('worker-api-enter', function (Request $request): array {
            $key = $request->input('deviceKeyId');

            return [
                Limit::perMinute(300)->by('worker-api-enter-ip:'.$request->ip()),
                ...(is_string($key) ? [Limit::perMinute(12)->by('worker-api-enter-key:'.hash('sha256', mb_strtolower($key)))] : []),
            ];
        });

        // The app, with a session: per address 600 a minute, and per session 60. Only the token's hash names its counter.
        RateLimiter::for('worker-api-session', fn (Request $request): array => [
            Limit::perMinute(600)->by('worker-api-session-ip:'.$request->ip()),
            Limit::perMinute(60)->by('worker-api-session:'.hash('sha256', (string) $request->bearerToken())),
        ]);

        // Asking for a link: per address 10 a minute; per email 5 an hour, whatever the address. Only the hash of the email
        // (as it is compared: trimmed and in lower case) names its counter.
        RateLimiter::for('worker-link-request', function (Request $request): array {
            $email = $request->input('email');

            return [
                Limit::perMinute(10)->by('worker-link-request-ip:'.$request->ip()),
                ...(is_string($email) ? [Limit::perHour(5)->by('worker-link-request-email:'.hash('sha256', mb_strtolower(trim($email))))] : []),
            ];
        });

        // Registering a key takes three requests (the page, the options, the key): per address.
        RateLimiter::for('worker-key', fn (Request $request): Limit => Limit::perMinute(30)->by('worker-key-ip:'.$request->ip()));

        // Proving takes two or three requests (the page, the options or the code, the signature or the check): per address,
        // and per session so one browser cannot hammer the codes. The session id's hash names its counter.
        RateLimiter::for('worker-proof', fn (Request $request): array => [
            Limit::perMinute(60)->by('worker-proof-ip:'.$request->ip()),
            Limit::perMinute(20)->by('worker-proof-session:'.hash('sha256', $request->session()->getId())),
        ]);

        // The device key of the app takes a challenge, the key and, every time the person opens their start, a renewal of the pass:
        // per address 30 a minute, and per session 20. The session id's hash names its counter.
        RateLimiter::for('worker-device-key', fn (Request $request): array => [
            Limit::perMinute(30)->by('worker-device-key-ip:'.$request->ip()),
            Limit::perMinute(20)->by('worker-device-key-session:'.hash('sha256', $request->session()->getId())),
        ]);

        // Opening a link takes two requests (the page, «Continuar»): per address, and per link, so guessing or replaying one is
        // slowed down even from many addresses. Only the link's hash names its counter.
        // The short address of a notice's button: the code is no secret, only a cap per address, as entering (a shift behind one
        // router opens the same notice at once).
        RateLimiter::for('worker-notice', fn (Request $request): Limit => Limit::perMinute(300)->by('worker-notice-ip:'.$request->ip()));

        RateLimiter::for('worker-link', fn (Request $request): array => [
            Limit::perMinute(30)->by('worker-link-ip:'.$request->ip()),
            Limit::perMinute(10)->by('worker-link-token:'.hash('sha256', is_string($token = $request->route('token')) ? $token : '')),
        ]);

        // The pages of every tool in the person's session (`portal.*` under `me/{slug}/...`): per browser session, so a room on
        // one Wi-Fi can use theirs at once, never one bucket for everyone; and a generous cap per address. Sending is harder.
        // The session id's hash names its counter.
        $session = fn (Request $request): string => 'portal-session:'.hash('sha256', $request->session()->getId());
        RateLimiter::for('portal-views', fn (Request $request): array => [
            Limit::perMinute(30)->by($session($request)),
            Limit::perMinute(600)->by('portal-address:'.$request->ip()),
        ]);
        RateLimiter::for('portal-actions', fn (Request $request): array => [
            Limit::perMinute(10)->by($session($request)),
            Limit::perMinute(300)->by('portal-actions-address:'.$request->ip()),
        ]);
    }
}
