<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Tenancy\Models\Tenant;

/*
 * Someone answers by the open link on a phone: the welcome says what is kept, one section per screen, «Siguiente» and
 * «Atrás», nothing moves on by itself, and a section that a rule hides never shows.
 */

const RESPOND_LINK = 'Rz3Np8Qw1Lk6Tb9Vm2Xc5Hd7Jf0Gs4Ae1UiOyPqZ';

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

/** An open-link application of Aceros del Norte, open since yesterday, at /s/RESPOND_LINK. */
function respondSurvey(SurveyMode $mode = SurveyMode::Anonymous, array $overrides = []): Application
{
    $tenant = surveysCompany();
    $tenant->update(['trade_name' => 'Aceros del Norte']);
    workIn($tenant);
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'mode' => $mode, 'name' => 'Satisfacción de capacitación', 'mode_locked_at' => now()]);
    $version = SurveyVersion::factory()->frozen()->create([
        'tenant_id' => $tenant->id,
        'survey_id' => $survey->id,
        'definition' => validSurveyDefinition($mode === SurveyMode::Anonymous ? 'anonymous-training' : 'identified-every-extra'),
    ]);

    return Application::factory()->open()->create([
        'tenant_id' => $tenant->id,
        'survey_id' => $survey->id,
        'version_id' => $version->id,
        'entry' => EntryChannel::OpenLink,
        'field_values' => $mode === SurveyMode::Anonymous ? ['f_course01' => 'Seguridad en almacén', 'f_teacher1' => 'Laura Pérez'] : [],
        'public_token_hash' => hash('sha256', RESPOND_LINK),
        ...$overrides,
    ]);
}

/** Clicks the option `$value` of the question `$key`, as a finger would on its row. */
function chooseAnswer(string $key, string $value): string
{
    return "() => { document.querySelector('input[name=\"{$key}\"][value=\"{$value}\"]').click(); return true; }";
}

it('welcomes with what the anonymous survey keeps and the fields of the application', function (bool $dark, bool $mobile): void {
    respondSurvey();

    visitPage('surveys/respond', '/s/'.RESPOND_LINK, $dark, $mobile)
        ->assertSee('Aceros del Norte')
        ->assertSee('Anónima')
        ->assertSee('Satisfacción de capacitación')
        ->assertSee('Sus respuestas son anónimas: no se guarda su nombre ni la hora en que contesta.')
        ->assertSee('Seguridad en almacén')
        ->assertSee('Laura Pérez')
        ->assertSee('Empezar')
        ->assertDontSee('mínimo de personas')
        // In the middle of a survey the seal is the image alone.
        ->assertScript('() => document.querySelectorAll("footer img[src*=humetria-sello]").length > 0 && document.querySelector("footer a") === null', true);
})->with($looks);

it('welcomes an identified survey with the name it keeps and RH reads', function (bool $dark, bool $mobile): void {
    respondSurvey(SurveyMode::Identified);

    visitPage('surveys/respond', '/s/'.RESPOND_LINK, $dark, $mobile)
        ->assertSee('Con su nombre')
        ->assertSee('Esta encuesta registra su nombre junto con sus respuestas y RH puede verlas.')
        ->assertSee('Su nombre completo');
})->with($looks);

it('warns of a very small group when the company set no minimum', function (): void {
    respondSurvey(overrides: ['min_group' => 1]);

    visitPage('surveys/respond', '/s/'.RESPOND_LINK, mobile: true)
        ->assertSee('Su empresa no fijó un mínimo de personas por grupo');
});

it('says why it takes no answers', function (array $overrides, ?Closure $stop, string $title, bool $dark, bool $mobile): void {
    $application = respondSurvey(overrides: $overrides);
    if ($stop !== null) {
        $stop(Tenant::query()->findOrFail($application->tenant_id));
    }

    visitPage('surveys/respond', '/s/'.RESPOND_LINK, $dark, $mobile)
        ->assertSee($title)
        ->assertDontSee('Empezar')
        ->assertDontSee('¿Tomó el curso completo?');
})->with([
    'not open yet' => [['status' => ApplicationStatus::Scheduled, 'opens_on' => now()->addDays(3)->toDateString()], null, 'Esta encuesta abre el'],
    'closed' => [['status' => ApplicationStatus::Closed], null, 'Esta encuesta ya cerró'],
    'not available' => [[], fn (Tenant $tenant) => resolve(App\Modules\Tenancy\Actions\RevokeModule::class)->handle($tenant, 'custom_surveys', 'Fin del piloto', superadmin()), 'La encuesta no está disponible por ahora'],
])->with(['light mobile' => [false, true], 'dark desktop' => [true, false]]);

it('answers on a 375 px phone: choosing never moves on, the hidden section never shows, «Atrás» keeps what was written', function (): void {
    $application = respondSurvey();

    $page = visit('/s/'.RESPOND_LINK)->resize(375, 812)->click('Empezar')
        ->assertSee('Sección 1 de 2')
        ->assertSee('Pregunta 1 · Obligatoria');
    $page->script(chooseAnswer('q_complete', 'no'));
    $page->script(chooseAnswer('q_format01', 'Presencial'));
    // Choosing only marks it.
    $page->assertSee('Sección 1 de 2')->assertSee('¿Tomó el curso completo?')
        ->click('Siguiente')
        ->assertSee('Sección 2 de 2')
        ->assertDontSee('El instructor')
        ->assertDontSee('En línea')
        ->type('#answer-q_long0001', 'ZZ-comentario-del-teléfono')
        ->click('Atrás')
        ->assertSee('Sección 1 de 2')
        ->assertScript("() => document.querySelector('input[name=\"q_complete\"][value=\"no\"]').checked", true)
        ->click('Siguiente')
        ->assertValue('#answer-q_long0001', 'ZZ-comentario-del-teléfono')
        ->click('Enviar respuestas')
        ->assertSee('Gracias por contestar')
        ->assertSee('No se guardó su nombre ni la hora.')
        // Once answered the seal takes to the landing, measured as the end of a survey and sending no referrer.
        ->assertPresent('footer a[href="/?utm_source=sello&utm_medium=producto&utm_campaign=hecho-con&utm_content=encuesta-fin"][rel="noopener noreferrer"]')
        ->assertNoJavaScriptErrors();

    expect(AnonymousResponse::query()->sole()->answers)->toEqual(['q_complete' => 'no', 'q_format01' => 'Presencial'])
        ->and(AnonymousComment::query()->sole()->only(['application_id', 'question_key', 'body']))->toBe(['application_id' => $application->id, 'question_key' => 'q_long0001', 'body' => 'ZZ-comentario-del-teléfono']);
});

it('shows the section a rule opens, with its scale, matrix and recommendation, and sends their numbers', function (): void {
    respondSurvey();

    $page = visit('/s/'.RESPOND_LINK)->resize(375, 812)->click('Empezar');
    $page->script(chooseAnswer('q_complete', 'yes'));
    $page->script(chooseAnswer('q_format01', 'Presencial'));
    $page->click('Siguiente')->assertSee('Sección 2 de 3')->assertSee('El instructor')->assertSee('Nada probable');
    foreach ([['q_clarity1', '4'], ['q_matrix01-0', '5'], ['q_matrix01-1', '3'], ['q_nps00001', '9']] as [$key, $value]) {
        $page->script(chooseAnswer($key, $value));
    }
    $page->assertSee('Su respuesta: 9 de 10')
        ->click('Siguiente')->assertSee('Sección 3 de 3')
        ->click('Enviar respuestas')->assertSee('Gracias por contestar');

    expect(AnonymousResponse::query()->sole()->answers)->toEqual(['q_complete' => 'yes', 'q_format01' => 'Presencial', 'q_clarity1' => 4, 'q_matrix01' => [5, 3], 'q_nps00001' => 9]);
});

it('stays on the section and says, beside it, which required question is missing', function (bool $dark): void {
    respondSurvey();

    $page = visitPage('surveys/respond', '/s/'.RESPOND_LINK, $dark, true, fn ($page) => $page->click('Empezar'));
    $page->script(chooseAnswer('q_complete', 'no'));
    $page->click('Siguiente')
        ->assertSee('Sección 1 de 2')
        ->assertSee('Esta pregunta es obligatoria.');

    expect(AnonymousResponse::query()->count())->toBe(0);
})->with(['light' => false, 'dark' => true]);

it('asks an identified survey for the name before the first question, and keeps it with the answers', function (): void {
    respondSurvey(SurveyMode::Identified);

    $page = visit('/s/'.RESPOND_LINK)->resize(375, 812)->click('Empezar')
        ->assertSee('Escriba su nombre.')
        ->assertDontSee('Sección 1 de 1')
        ->type('#respondent-name', 'Ana López')
        ->click('Empezar')
        ->type('#answer-q_number01', '42');
    $page->script(chooseAnswer('q_other001', '__other__'));
    $page->type('input[aria-label="Su respuesta en «Otra»"]', 'Almacén')
        ->click('Enviar respuestas')
        ->assertSee('Gracias por contestar')
        ->assertSee('Sus respuestas llegaron con su nombre.');

    expect(IdentifiedResponse::query()->sole()->only(['respondent_name', 'answers']))->toEqual(['respondent_name' => 'Ana López', 'answers' => ['q_number01' => 42, 'q_other001' => '__other__', 'q_other001.other' => 'Almacén']]);
});

it('says it closed when it closed while the person answered', function (): void {
    $application = respondSurvey();

    $page = visit('/s/'.RESPOND_LINK)->resize(375, 812)->click('Empezar');
    $page->script(chooseAnswer('q_complete', 'no'));
    $page->script(chooseAnswer('q_format01', 'Mixto'));
    $page->click('Siguiente');
    $application->update(['status' => ApplicationStatus::Closed]);
    $page->click('Enviar respuestas')->assertSee('Esta encuesta ya cerró');

    expect(AnonymousResponse::query()->count())->toBe(0);
});

it('takes the person to the first question still missing, far down the section', function (): void {
    respondSurvey();

    $page = visit('/s/'.RESPOND_LINK)->resize(375, 812)->click('Empezar');
    $page->script(chooseAnswer('q_complete', 'yes'));
    $page->script(chooseAnswer('q_format01', 'Presencial'));
    $page->click('Siguiente');
    foreach ([['q_clarity1', '4'], ['q_matrix01-0', '5'], ['q_matrix01-1', '3']] as [$key, $value]) {
        $page->script(chooseAnswer($key, $value));
    }
    $page->script('() => { window.scrollTo(0, 0); return true; }');
    $page->click('Siguiente')
        ->assertSee('Sección 2 de 3')
        ->assertScript('() => new Promise((done) => setTimeout(() => { const box = document.querySelector("[role=alert]").getBoundingClientRect(); done(box.top >= 0 && box.bottom <= window.innerHeight); }, 400))', true);
});

it('shows beside its question what the server refused, on the same section, with the name kept', function (): void {
    respondSurvey(SurveyMode::Identified);

    $page = visit('/s/'.RESPOND_LINK)->resize(375, 812)
        ->type('#respondent-name', 'Ana López')
        ->click('Empezar')
        ->type('#answer-q_number01', 'doce');
    $page->script(chooseAnswer('q_other001', 'Ventas'));
    $page->click('Enviar respuestas')
        ->assertSee('Escriba un número.')
        ->assertSee('Sección 1 de 1')
        ->assertValue('#answer-q_number01', 'doce')
        ->click('Atrás')
        ->assertValue('#respondent-name', 'Ana López')
        ->assertNoJavaScriptErrors();

    expect(IdentifiedResponse::query()->count())->toBe(0);
});

/** The text of the elements an element is described by, joined. */
function describedText(string $selector): string
{
    return "() => (document.querySelector('{$selector}').getAttribute('aria-describedby') ?? '').split(' ').map((id) => document.getElementById(id)?.textContent ?? '').join(' | ')";
}

it('reads each error with its field and the recommendation with its question', function (): void {
    respondSurvey(SurveyMode::Identified);

    $page = visit('/s/'.RESPOND_LINK)->resize(375, 812)->click('Empezar');
    $page->assertScript(describedText('#respondent-name'), 'Escríbalo como quiere que RH lo lea. | Escriba su nombre.');
    $page->type('#respondent-name', 'Ana López')->click('Empezar')->click('Enviar respuestas')
        ->assertScript(describedText('#answer-q_number01'), 'Esta pregunta es obligatoria.')
        ->assertScript(describedText('fieldset:has(input[name="q_other001"])'), 'Esta pregunta es obligatoria.');
});

it('names the question in the legend of the recommendation', function (): void {
    respondSurvey();

    $page = visit('/s/'.RESPOND_LINK)->resize(375, 812)->click('Empezar');
    $page->script(chooseAnswer('q_complete', 'yes'));
    $page->script(chooseAnswer('q_format01', 'Presencial'));
    $page->click('Siguiente')->click('Siguiente')
        ->assertScript("() => document.querySelector('fieldset:has(input[name=\"q_nps00001\"]) legend').textContent", '¿Recomendaría este curso? Elija un número del 0 al 10.')
        ->assertScript(describedText('fieldset:has(input[name="q_nps00001"])'), 'Esta pregunta es obligatoria.')
        ->assertScript(describedText('fieldset:has(input[name="q_matrix01-0"])'), 'Esta pregunta es obligatoria.');
});

it('says there is no signal when sending by the open link, and sends only when the person taps again', function (): void {
    respondSurvey();

    $page = visit('/s/'.RESPOND_LINK)->resize(375, 812)->click('Empezar');
    $page->script(chooseAnswer('q_complete', 'no'));
    $page->script(chooseAnswer('q_format01', 'Presencial'));
    $page->click('Siguiente');
    // Every request fails as without a network until `__offline` is turned off.
    $page->script('() => { const send = XMLHttpRequest.prototype.send; window.__offline = true; XMLHttpRequest.prototype.send = function (...args) { if (window.__offline) { setTimeout(() => this.onerror?.(), 0); return; } send.apply(this, args); }; return true; }');
    $page->click('Enviar respuestas')
        ->assertSee('Sin conexión:')
        ->assertSee('toque «Enviar respuestas»')
        ->assertNoJavaScriptErrors();

    // Back online, nothing goes by itself: a request that arrived but lost its answer would count twice.
    $page->script('() => { window.__offline = false; window.dispatchEvent(new Event("online")); return new Promise((done) => setTimeout(() => done(true), 500)); }');
    expect(AnonymousResponse::query()->count())->toBe(0);
    $page->assertSee('Sin conexión:')
        ->click('Enviar respuestas')
        ->assertSee('Gracias por contestar')
        ->assertDontSee('Sin conexión:')
        ->assertScript("() => Object.keys(localStorage).some((key) => key.startsWith('humetria:survey:'))", false);

    expect(AnonymousResponse::query()->count())->toBe(1);
});

it('drops what the server refused beside a question once the person corrects it', function (): void {
    respondSurvey(SurveyMode::Identified);

    $page = visit('/s/'.RESPOND_LINK)->resize(375, 812)
        ->type('#respondent-name', 'Ana López')
        ->click('Empezar')
        ->type('#answer-q_number01', 'doce');
    $page->script(chooseAnswer('q_other001', 'Ventas'));
    $page->click('Enviar respuestas')
        ->assertSee('Escriba un número.')
        ->type('#answer-q_number01', '12')
        ->assertDontSee('Escriba un número.')
        ->assertScript("() => document.querySelector('#answer-q_number01').getAttribute('aria-invalid')", 'false');
});
