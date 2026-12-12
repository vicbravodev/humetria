<?php

declare(strict_types=1);

use App\Http\ErrorPage;
use App\Http\Middleware\AnnounceRenderMode;
use App\Http\Middleware\AssignRequestContext;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EndRevokedImpersonation;
use App\Http\Middleware\ForbidWhileImpersonating;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustCloudflare;
use App\Modules\Billing\Exceptions\MailQuotaExceeded;
use App\Modules\Billing\Exceptions\StorageQuotaExceeded;
use App\Modules\Billing\Exceptions\WhatsAppQuotaExceeded;
use App\Support\CompanySignInLink;
use App\Support\PostHogExceptions;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // The API of the person's app, outside the `web` group.
        then: function (): void {
            require __DIR__.'/../routes/worker-api.php';
            require __DIR__.'/../routes/attendance-app.php';
            require __DIR__.'/../routes/leave-app.php';
            require __DIR__.'/../routes/expenses-app.php';
            require __DIR__.'/../routes/onboarding-app.php';
            require __DIR__.'/../routes/signatures-app.php';
            require __DIR__.'/../routes/notifications-app.php';
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // First of the global stack: every response gets the headers, even the ones the router answers itself.
        $middleware->prepend(SecurityHeaders::class);
        // After TrustProxies (global stack): the person's address behind Cloudflare, before any throttle reads it.
        $middleware->append(TrustCloudflare::class);

        // Outside local and tests, only the domain of APP_URL (and its subdomains) is answered: a forged Host or X-Forwarded-Host
        // never makes the links the app builds. Plus the container's own health check (compose.production.yaml: 127.0.0.1:8080/up).
        $middleware->trustHosts(at: ['^127\.0\.0\.1$', '^localhost$']);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // A guest who opens a page of a company's panel goes to that company's own sign-in (M4), which brings them back to the
        // page; anything else, to the general one. A company that is not there answers there the same 404 as its sign-in.
        $middleware->redirectGuestsTo(function (Request $request): string {
            $slug = $request->route()?->originalParameter('tenant');

            // Only what company.login takes (routes/sso.php): any other address could never be a company.
            $branded = is_string($slug) && preg_match('/^[a-z0-9-]+$/', $slug) === 1 && CompanySignInLink::within('/'.$request->path(), $slug);

            return $branded ? route('company.login', $slug) : route('login');
        });

        $middleware->web(append: [
            // The id first, so even a revoked request's log line has one.
            AssignRequestId::class,
            // A session opened before its password changed (a reset, a stolen device) ends on its next request, whatever the
            // session driver: the session keeps the password it was opened with.
            AuthenticateSession::class,
            // Before the user's context: a revoked impersonation must not be tagged as the owner's request.
            EndRevokedImpersonation::class,
            AssignRequestContext::class,
            ForbidWhileImpersonating::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            // After Inertia: it reads whether Node's render made it into the page.
            AnnounceRenderMode::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Survey answers never go back into the session, even from a submission that fails validation (criterio C-22), nor
        // the name written on an identified open link.
        $exceptions->dontFlash(['answers', 'comments', 'respondent_name']);

        // Before the callbacks below, which stop the chain (return false): a failed query or mail is exactly what must reach
        // PostHog's error tracking, by class and trace only (App\Support\PostHogExceptions). Laravel only calls it for what it reports.
        $exceptions->report(PostHogExceptions::report(...));

        // A failed query's message embeds its bindings (emails, phones, answers…). Report it without them.
        $exceptions->report(function (QueryException $exception): false {
            Log::error('database.query_failed', [
                'sql' => $exception->getSql(),
                'code' => (string) $exception->getCode(),
                'connection' => $exception->getConnectionName(),
            ]);

            return false;
        });

        // A mail server's refusal usually quotes the recipient's address. Report it by class and code only.
        $exceptions->report(function (TransportExceptionInterface $exception): false {
            Log::error('mail.send_failed', [
                'exception' => class_basename($exception),
                'code' => (string) $exception->getCode(),
            ]);

            return false;
        });

        // A file or a bulk send that does not fit in what the plan includes: a form is sent back to its page with the reason as a toast (any form,
        // whatever its fields are called); a client that asks for JSON gets a 422 with the same words.
        $exceptions->render(function (StorageQuotaExceeded|MailQuotaExceeded|WhatsAppQuotaExceeded $exception, Request $request): RedirectResponse|Response {
            if ($request->expectsJson() && ! $request->hasHeader(Header::INERTIA)) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return back();
        });

        // The app decides by a fixed code, never by a message (contract docs/api/registro-e-inicio.md).
        $exceptions->render(function (ValidationException|NotFoundHttpException|ThrottleRequestsException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/worker/*')) {
                return null;
            }

            return match (true) {
                $exception instanceof ValidationException => response()->json(['code' => 'invalid_request'], 422),
                $exception instanceof NotFoundHttpException => response()->json(['code' => 'not_found'], 404),
                default => response()->json(['code' => 'too_many_requests'], 429, $exception->getHeaders()),
            };
        });

        // Inertia would show the bare 429 of a submit in a modal: send it back with a toast. A visit (GET) gets
        // errors/429 instead: sent back, a page over its own limit would redirect to itself forever.
        $exceptions->render(function (ThrottleRequestsException $exception, Request $request): ?RedirectResponse {
            if (! $request->hasHeader(Header::INERTIA) || $request->isMethodSafe()) {
                return null;
            }

            // What a person opens with their own link speaks "usted"; the panel, "tú".
            Inertia::flash('toast', ['type' => 'error', 'message' => $request->routeIs(...ErrorPage::WORKER_ROUTES)
                ? 'Demasiados intentos. Espere un minuto y vuelva a intentarlo.'
                : 'Demasiados intentos. Espera un minuto y vuelve a intentarlo.']);

            return back();
        });

        // A survey left open longer than the session expires its page: back to the survey instead of the panel's 419,
        // with a word in "usted". A personal link keeps the answers on the person's device, so sending again is all it takes;
        // an open link or a tablet keeps nothing (a shared phone or tablet must leave nothing behind): it is opened again.
        $exceptions->render(function (HttpException $exception, Request $request): ?RedirectResponse {
            if ($exception->getStatusCode() !== 419 || ! $request->routeIs('survey.*', 'engagement.survey.*', 'surveys.kiosk.*', 'surveys.respond.*', 'surveys.open.*')) {
                return null;
            }

            Inertia::flash('toast', ['type' => 'info', 'message' => match (true) {
                // Nothing is kept on that device, but the answers are still on screen: sending again goes through.
                $request->routeIs('surveys.open.*', 'surveys.kiosk.*') => 'Su sesión venció. Toque «Enviar respuestas» de nuevo.',
                default => 'La página se actualizó por seguridad. Sus respuestas siguen guardadas en este dispositivo: envíelas de nuevo.',
            }]);

            // A custom survey (its links and modo tableta), left open past its session: the same survey, at the same address.
            if ($request->routeIs('surveys.kiosk.*', 'surveys.respond.*', 'surveys.open.*')) {
                return redirect()->to($request->url());
            }

            return redirect()->route($request->routeIs('engagement.survey.*') ? 'engagement.survey.show' : 'survey.show', Arr::only($request->route()?->parameters() ?? [], 'token'));
        });

        $exceptions->respond(fn (Response $response, Throwable $exception, Request $request): Response => app(ErrorPage::class)->respond($response, $request, $exception));

        $exceptions->shouldRenderJsonWhen(
            // What a phone calls to mark without a connection (the tickets, and the delivery of marks) answers JSON whatever it asks for.
            fn (Request $request) => $request->is('api/*', 'me/*/tickets', 'me/*/punch/offline') || $request->expectsJson(),
        );
    })->create();
