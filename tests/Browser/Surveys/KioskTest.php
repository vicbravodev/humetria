<?php

declare(strict_types=1);

use App\Modules\Sso\Contracts\SsoSession;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\SurveyClock;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Foundation\Application as Container;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/*
 * Modo tableta in the browser: whoever manages an open link opens it on a tablet from the page of the application, asked
 * first; the panel signs out, and people answer one after another with nothing left between them.
 */

/** An open-link application of acme's owner, open from yesterday to tomorrow, of the anonymous training fixture. */
function tabletApplication(): Application
{
    $tenant = surveysPanel();
    $owner = auth()->user() ?? throw new RuntimeException('Nobody is signed in.');
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => $owner->id, 'name' => 'Satisfacción de capacitación', 'mode_locked_at' => now()]);
    $version = SurveyVersion::factory()->frozen()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => validSurveyDefinition('anonymous-training')]);

    return Application::factory()->open()->openLink()->create([
        'tenant_id' => $tenant->id,
        'survey_id' => $survey->id,
        'version_id' => $version->id,
        'name' => 'Seguridad en almacén · Monterrey',
        'opens_on' => SurveyClock::today()->subDay()->toDateString(),
        'closes_on' => SurveyClock::today()->addDay()->toDateString(),
    ]);
}

function tabletApplicationPage(Application $application): string
{
    return "/admin/acme/surveys/{$application->survey_id}/applications/{$application->id}";
}

/** From the page of the application: «Abrir modo tableta», then the same answer in its dialog. */
function openTablet(mixed $page): mixed
{
    return $page->click('Abrir modo tableta')
        ->assertSee('¿Abrir el modo tableta en este equipo?')
        ->click('[role="dialog"] button[type="submit"]');
}

/** Clicks the option `$value` of the question `$key`, as a finger would on its row. */
function tapTabletAnswer(string $key, string $value): string
{
    return "() => { document.querySelector('input[name=\"{$key}\"][value=\"{$value}\"]').click(); return true; }";
}

/** Whether `$marker` is anywhere a browser could keep it: the controls, the URL, the history, either storage. */
function tabletRemembers(string $marker): string
{
    return "() => [...[...document.querySelectorAll('input, textarea')].map((field) => field.value), location.href, JSON.stringify(history.state), JSON.stringify({ ...localStorage, ...sessionStorage })].join('|').includes('{$marker}')";
}

it('asks before opening modo tableta, with what it does to the session', function (bool $dark, bool $mobile): void {
    $application = tabletApplication();

    visitPage('surveys/application', tabletApplicationPage($application), $dark, $mobile, fn ($page) => $page->click('Abrir modo tableta'))
        ->assertSee('¿Abrir el modo tableta en este equipo?')
        ->assertSee('Se cierra tu sesión aquí y la tableta queda lista para contestar «Seguridad en almacén · Monterrey» hasta que la aplicación cierre.')
        ->assertSee('Úsalo en una tableta de la empresa, no en tu computadora.')
        ->assertSee('Si extiendes el cierre, la tableta sigue funcionando sin tocarla.');
})->with([
    'light desktop' => [false, false],
    'dark mobile' => [true, true],
]);

it('says why modo tableta stays shut for whoever came in with single sign-on, with no button to open it', function (bool $dark, bool $mobile): void {
    $application = tabletApplication();
    app()->instance(SsoSession::class, new class implements SsoSession
    {
        public function signedIn(int $userId): bool
        {
            return true;
        }

        // Signed in through the platform's provider: a session confined to no company.
        public function confinedTo(int $userId): ?array
        {
            return null;
        }
    });

    visitPage('surveys/application', tabletApplicationPage($application), $dark, $mobile)
        ->assertSee('Modo tableta')
        ->assertSee('Para abrir la tableta, entra con tu contraseña.')
        ->assertDontSee('Abrir modo tableta');
})->with([
    'light desktop' => [false, false],
    'dark mobile' => [true, true],
]);

it('opens the tablet from the panel, signed out, with the survey ready', function (bool $dark, bool $mobile): void {
    $application = tabletApplication();

    visitPage('surveys/kiosk', tabletApplicationPage($application), $dark, $mobile, fn ($page) => openTablet($page))
        ->assertSee('Satisfacción de capacitación')
        ->assertSee('Para volver al panel, inicie sesión otra vez.')
        ->assertSee('Al terminar, la pantalla se limpia sola para la siguiente persona. No se guarda nada en esta tableta.')
        ->assertSee('Empezar');
})->with([
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
]);

it('thanks, counts down and clears into a blank survey; nothing of the person before stays anywhere', function (): void {
    $application = tabletApplication();

    // What the panel leaves in the browser, keyed by the person and the company, as Humi and the first steps do.
    $panel = visit(tabletApplicationPage($application))->resize(1024, 768);
    $panel->script("() => { localStorage.setItem('humi.suggestions.1.acme', '{}'); sessionStorage.setItem('humetria:first-steps-tour', 'acme:team'); return true; }");
    $page = openTablet($panel)->assertSee('Empezar')
        ->assertScript('() => Object.keys({ ...localStorage, ...sessionStorage }).filter((key) => key !== "appearance")', [])
        ->click('Empezar');
    $page->script(tapTabletAnswer('q_complete', 'no'));
    $page->script(tapTabletAnswer('q_format01', 'Presencial'));
    $page->click('Siguiente')
        ->type('#answer-q_long0001', 'ZZ-tableta-primera')
        ->click('Enviar respuestas')
        ->assertSee('Gracias. Su respuesta llegó.')
        ->assertSee('Se limpia en')
        ->assertSee('Empezar una encuesta nueva')
        ->assertScript(tabletRemembers('ZZ-tableta-primera'), false);

    // After kiosk_reset_seconds the survey is blank again, at the same address.
    // Pest retries each assertion until its timeout (15 s), longer than the 5 s of the reset.
    $page->assertDontSee('Gracias. Su respuesta llegó.')->assertSee('Empezar')
        ->assertScript('() => location.pathname', "/s/k/acme/{$application->id}")
        ->click('Empezar')
        ->assertScript("() => [...document.querySelectorAll('input[name=\"q_complete\"]')].some((input) => input.checked)", false)
        ->assertScript(tabletRemembers('ZZ-tableta-primera'), false);

    expect(AnonymousResponse::query()->where('application_id', $application->id)->count())->toBe(1)
        ->and(AnonymousComment::query()->sole()->body)->toBe('ZZ-tableta-primera');
});

it('starts a new survey at once from the thanks, and «Atrás» never shows the answers before', function (): void {
    $application = tabletApplication();

    $page = openTablet(visit(tabletApplicationPage($application))->resize(768, 1024))->click('Empezar');
    $page->script(tapTabletAnswer('q_complete', 'no'));
    $page->script(tapTabletAnswer('q_format01', 'Mixto'));
    $page->click('Siguiente')
        ->type('#answer-q_long0001', 'ZZ-tableta-atras')
        ->click('Enviar respuestas')
        ->assertSee('Gracias. Su respuesta llegó.')
        ->click('Empezar una encuesta nueva')
        ->assertSee('Empezar')
        ->assertDontSee('Gracias. Su respuesta llegó.');

    // «Atrás» has landed once the browser says so: nothing left to wait for.
    $page->script('() => { window.wentBack = false; window.addEventListener("popstate", () => { window.wentBack = true; }); history.back(); }');
    $page->assertScript('window.wentBack', true)
        ->assertDontSee('ZZ-tableta-atras')
        ->assertScript(tabletRemembers('ZZ-tableta-atras'), false);
});

it('takes a submission whose session expired overnight back to the same survey, with the answers still on screen', function (): void {
    $application = tabletApplication();
    $page = openTablet(visit(tabletApplicationPage($application))->resize(1024, 768))->click('Empezar');
    $page->script(tapTabletAnswer('q_complete', 'no'));
    $page->script(tapTabletAnswer('q_format01', 'Presencial'));
    $page->click('Siguiente')->type('#answer-q_long0001', 'ZZ-tableta-noche');

    // The session runs out overnight: forget what this process still holds and let the real CSRF check run, for a browser
    // that sends no Fetch Metadata (as tests/Browser/SurveyTest.php does).
    $this->travel((int) config('session.lifetime') + 1)->minutes();
    app('session')->driver()->flush();
    app()->bind(PreventRequestForgery::class, fn (Container $app) => new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery
    {
        public function handle($request, Closure $next)
        {
            $request->headers->remove('Sec-Fetch-Site');

            return parent::handle($request, $next);
        }

        protected function runningUnitTests()
        {
            return false;
        }
    });

    $page->click('Enviar respuestas')
        ->assertSee('Su sesión venció. Toque «Enviar respuestas» de nuevo.')
        ->assertPathIs("/s/k/acme/{$application->id}")
        ->assertValue('#answer-q_long0001', 'ZZ-tableta-noche')
        ->click('Enviar respuestas')
        ->assertSee('Gracias. Su respuesta llegó.');

    expect(AnonymousComment::query()->sole()->body)->toBe('ZZ-tableta-noche');
});

it('never shows the panel again with «Atrás» once the tablet is open: the browser asks the server, which asks to sign in', function (): void {
    $application = tabletApplication();

    $page = openTablet(visit(tabletApplicationPage($application))->resize(1024, 768))->assertSee('Empezar');
    $page->script('() => history.back()');

    // Signed out, the panel sends it to the company's own sign-in, never to the panel.
    $page->assertPathIs('/admin/acme/login')
        ->assertDontSee('Laura Garza')
        ->assertDontSee('Seguridad en almacén · Monterrey')
        ->assertNoJavaScriptErrors();

    // The tablet still answers, with its cookie.
    openPath($page, "/s/k/acme/{$application->id}")->assertSee('Empezar');
});

/** Moves the tablet's clock `$seconds` ahead of now (Date.now only), as two idle minutes would. */
function tabletClockAhead(int $seconds): string
{
    return "() => { if (!window.kioskAhead) { const real = Date.now.bind(Date); window.kioskAhead = 0; Date.now = () => real() + window.kioskAhead; } window.kioskAhead = {$seconds} * 1000; return 'ahead'; }";
}

it('asks «¿Sigue contestando?» after two idle minutes, keeps the answers on «Sí», and starts over blank 30 s later with no answer', function (): void {
    $application = tabletApplication();

    $page = openTablet(visit(tabletApplicationPage($application))->resize(1024, 768))->click('Empezar');
    $page->script(tapTabletAnswer('q_complete', 'no'));
    $page->script(tabletClockAhead(121));
    $page->assertSee('¿Sigue contestando?')
        // By its dialog: the text alone also matches the «Sí» of the question behind it.
        ->click('[role="dialog"] button:has-text("Sí, sigo contestando")')
        ->assertDontSee('¿Sigue contestando?')
        ->assertScript("() => document.querySelector('input[name=\"q_complete\"][value=\"no\"]').checked", true);

    // From the «Sí» on, two more idle minutes ask again; thirty seconds after that, with no answer, it starts over.
    $page->script(tabletClockAhead(121 + 121));
    $page->assertSee('¿Sigue contestando?');
    $page->script(tabletClockAhead(121 + 152));
    $page->assertSee('Empezar')
        ->assertDontSee('¿Sigue contestando?')
        ->assertDontSee('Sección 1 de 2')
        ->assertPathIs("/s/k/acme/{$application->id}");

    expect(AnonymousResponse::query()->count())->toBe(0);
});

it('clears the answers on screen when it starts over, even with the network down', function (): void {
    $application = tabletApplication();

    $page = openTablet(visit(tabletApplicationPage($application))->resize(1024, 768))->click('Empezar');
    $page->script(tapTabletAnswer('q_complete', 'no'));
    // Every request fails as without a network: the tablet cannot ask the server for a blank survey.
    $page->script('() => { const send = XMLHttpRequest.prototype.send; XMLHttpRequest.prototype.send = function () { setTimeout(() => this.onerror?.(), 0); }; return true; }');
    $page->script(tabletClockAhead(121));
    $page->assertSee('¿Sigue contestando?');
    $page->script(tabletClockAhead(152));
    $page->assertSee('Empezar')
        ->assertDontSee('¿Sigue contestando?')
        ->assertDontSee('Sección 1 de 2')
        ->click('Empezar')
        ->assertScript("() => document.querySelector('input[name=\"q_complete\"][value=\"no\"]').checked", false)
        ->assertNoJavaScriptErrors();
});

it('asks the browser to remember nothing typed on the tablet: neither the name nor a text nor «Otra»', function (): void {
    $application = tabletApplication();
    Survey::query()->update(['mode' => 'identified']);
    SurveyVersion::query()->update(['definition' => validSurveyDefinition('identified-every-extra')]);
    $off = fn (string $field): string => "() => document.querySelector('{$field}').getAttribute('autocomplete')";

    $page = openTablet(visit(tabletApplicationPage($application))->resize(1024, 768))
        ->assertScript($off('#respondent-name'), 'off')
        ->type('#respondent-name', 'Ana López')
        ->click('Empezar');
    $page->script(tapTabletAnswer('q_other001', '__other__'));
    $page->assertScript($off('#answer-q_number01'), 'off')
        ->assertScript($off('[aria-label="Su respuesta en «Otra»"]'), 'off');
});
