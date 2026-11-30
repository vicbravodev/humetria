<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Foundation\Application as Container;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/*
 * A person of the roster answers by the link of their message, on a phone, once: the link serves a single time and reopening
 * it reads «Ya contestó», with none of its questions.
 */

/** The invitation of a person of Aceros del Norte to an anonymous application by roster, open since yesterday; its token. */
function personalLinkInvitation(array $invitation = []): string
{
    $tenant = surveysCompany();
    $tenant->update(['trade_name' => 'Aceros del Norte']);
    workIn($tenant);
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'mode' => SurveyMode::Anonymous, 'name' => 'Satisfacción de capacitación', 'mode_locked_at' => now()]);
    $version = SurveyVersion::factory()->frozen()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => validSurveyDefinition('anonymous-training')]);
    $application = Application::factory()->open()->create([
        'tenant_id' => $tenant->id,
        'survey_id' => $survey->id,
        'version_id' => $version->id,
        'entry' => EntryChannel::Roster,
        'field_values' => ['f_course01' => 'Seguridad en almacén', 'f_teacher1' => 'Laura Pérez'],
    ]);

    return Invitation::factory()->create(['tenant_id' => $tenant->id, 'application_id' => $application->id, ...$invitation])->rotateToken();
}

/** Clicks the option `$value` of the question `$key`, as a finger would on its row. */
function personalChoose(string $key, string $value): string
{
    return "() => { document.querySelector('input[name=\"{$key}\"][value=\"{$value}\"]').click(); return true; }";
}

it('answers once on a 375 px phone, and reopening the link reads «Ya contestó»', function (): void {
    $token = personalLinkInvitation();

    $page = visit("/s/r/{$token}")->resize(375, 812)
        ->assertSee('Sus respuestas son anónimas: no se guarda su nombre ni la hora en que contesta.')
        ->assertDontSee('Su nombre completo')
        ->click('Empezar');
    $page->script(personalChoose('q_complete', 'no'));
    $page->script(personalChoose('q_format01', 'Presencial'));
    $page->click('Siguiente')
        ->assertSee('Sección 2 de 2')
        ->click('Enviar respuestas')
        ->assertSee('Gracias por contestar')
        ->assertNoJavaScriptErrors();

    visit("/s/r/{$token}")->resize(375, 812)
        ->assertSee('Ya contestó esta encuesta')
        ->assertDontSee('Empezar')
        ->assertDontSee('¿Tomó el curso completo?');
    expect(AnonymousResponse::query()->count())->toBe(1);
});

it('says it already answered, and that a cancelled link is no longer available', function (array $invitation, string $title, bool $dark, bool $mobile): void {
    $token = personalLinkInvitation($invitation);

    visitPage('surveys/respond', "/s/r/{$token}", $dark, $mobile)
        ->assertSee($title)
        ->assertDontSee('Empezar');
})->with([
    'answered' => [['answered' => true], 'Ya contestó esta encuesta'],
    'cancelled' => [['cancelled' => true], 'Este enlace ya no está disponible'],
])->with(['light mobile' => [false, true], 'dark desktop' => [true, false]]);

/** Every request fails as without a network until `__offline` is turned off. */
const PERSONAL_OFFLINE = '() => { const send = XMLHttpRequest.prototype.send; window.__offline = true; XMLHttpRequest.prototype.send = function (...args) { if (window.__offline) { setTimeout(() => this.onerror?.(), 0); return; } send.apply(this, args); }; return true; }';

it('says there is no signal when sending, and sends by itself, once, when it is back', function (): void {
    $token = personalLinkInvitation();

    $page = visit("/s/r/{$token}")->resize(375, 812)->click('Empezar');
    $page->script(personalChoose('q_complete', 'no'));
    $page->script(personalChoose('q_format01', 'Presencial'));
    $page->click('Siguiente');
    $page->script(PERSONAL_OFFLINE);
    $page->click('Enviar respuestas')
        ->assertSee('Sin conexión:')
        ->assertSee('se enviará sola cuando vuelva la señal')
        ->assertSee('Sección 2 de 2')
        ->assertNoJavaScriptErrors();

    expect(AnonymousResponse::query()->count())->toBe(0);

    $page->script('() => { window.__offline = false; window.dispatchEvent(new Event("online")); return true; }');
    $page->assertSee('Gracias por contestar')->assertDontSee('Sin conexión:')->assertNoJavaScriptErrors();

    expect(AnonymousResponse::query()->count())->toBe(1);
});

it('keeps the closed answers on the phone through a reload, never what was written, and forgets them once sent', function (): void {
    $token = personalLinkInvitation();

    $page = visit("/s/r/{$token}")->resize(375, 812)->click('Empezar');
    $page->script(personalChoose('q_complete', 'no'));
    $page->script(personalChoose('q_format01', 'Presencial'));
    $page->click('Siguiente')->type('#answer-q_long0001', 'ZZ-texto-del-teléfono');
    reloadPage($page)->click('Empezar')
        ->assertScript("() => document.querySelector('input[name=\"q_complete\"][value=\"no\"]').checked", true)
        ->assertScript("() => document.querySelector('input[name=\"q_format01\"][value=\"Presencial\"]').checked", true)
        ->assertScript("() => JSON.stringify({ ...localStorage }).includes('ZZ-texto')", false)
        ->click('Siguiente')
        ->assertValue('#answer-q_long0001', '')
        ->click('Enviar respuestas')
        ->assertSee('Gracias por contestar')
        ->assertScript("() => Object.keys(localStorage).some((key) => key.startsWith('humetria:survey:'))", false)
        ->assertNoJavaScriptErrors();

    expect(AnonymousResponse::query()->sole()->answers)->toEqual(['q_complete' => 'no', 'q_format01' => 'Presencial']);
});

it('takes a submission whose session expired back to the same survey, with the answers still there', function (): void {
    $token = personalLinkInvitation();
    $page = visit("/s/r/{$token}")->resize(375, 812)->click('Empezar');
    $page->script(personalChoose('q_complete', 'no'));
    $page->script(personalChoose('q_format01', 'Presencial'));
    $page->click('Siguiente')->type('#answer-q_long0001', 'ZZ-enlace-noche');

    // The session runs out: forget what this process still holds and let the real CSRF check run, for a browser that sends
    // no Fetch Metadata (as KioskTest does).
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
        ->assertSee('La página se actualizó por seguridad.')
        ->assertPathIs("/s/r/{$token}")
        ->assertValue('#answer-q_long0001', 'ZZ-enlace-noche')
        ->click('Enviar respuestas')
        ->assertSee('Gracias por contestar');

    expect(AnonymousComment::query()->sole()->body)->toBe('ZZ-enlace-noche');
});

it('shows the whole line of the pending surveys card on a 375 px phone, wrapped and never cut off', function (): void {
    personalLinkInvitation();
    $invitation = Invitation::query()->sole();
    $slug = App\Modules\Tenancy\Models\Tenant::query()->findOrFail($invitation->tenant_id)->slug;

    $page = visit("/me/{$slug}")->resize(375, 812);
    enteringTo($invitation->employee_id, 'Encuestas pendientes')($page);

    $line = "[...document.querySelectorAll('a span')].find((span) => span.textContent === 'Contéstelas antes de que cierren')";
    $page->assertSee('Contéstelas antes de que cierren')
        ->assertScript("() => { const line = {$line}; return line.scrollWidth <= line.clientWidth && getComputedStyle(line).textOverflow !== 'ellipsis'; }", true)
        ->assertNoJavaScriptErrors();
});
