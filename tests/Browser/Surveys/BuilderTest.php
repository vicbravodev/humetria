<?php

declare(strict_types=1);

use App\Modules\Surveys\Actions\CreateSurvey;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Tenancy\Models\Tenant;

/** A survey of acme from a template of Humetria, made by its owner; returns the address of its builder. */
function builderOfTemplate(Tenant $tenant, string $template, SurveyMode $mode = SurveyMode::Anonymous): string
{
    $owner = auth()->user() ?? throw new RuntimeException('Nobody is signed in.');
    $survey = resolve(CreateSurvey::class)->handle('Encuesta de prueba', $mode, $owner->id, $template);

    return "/admin/acme/surveys/{$survey->id}/builder/{$survey->versions()->sole()->id}";
}

/** The definition saved in the only survey of the test. */
function savedDefinition(): array
{
    return SurveyVersion::query()->latest('number')->firstOrFail()->definition;
}

it('opens the builder with its preview', function (bool $dark, bool $mobile): void {
    $url = builderOfTemplate(surveysPanel(), 'transport');

    visitPage('surveys/builder', $url, $dark, $mobile)
        ->assertSee('Versión 1 · Borrador')
        ->assertSee('Campos de la aplicación')
        ->assertSee('Mostrar esta sección solo si')
        ->assertSee('Vista previa en celular')
        ->assertNoJavaScriptErrors();
})->with([
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
]);

it('builds a survey from the Capacitación template and keeps every change after saving', function (): void {
    surveysPanel();
    $types = ['Opción única', 'Opción múltiple', 'Escala 1 a 5', 'Matriz', 'Índice de recomendación', 'Texto corto', 'Texto largo', 'Sí o no', 'Bloque de texto'];

    $page = visitPage('surveys/index', '/admin/acme/surveys')
        ->click('[aria-label="Usar la plantilla Satisfacción de capacitación"]')
        ->waitForText('Versión 1 · Borrador');
    foreach ($types as $type) {
        $page->click("section[aria-labelledby=\"agregar\"] button:has-text(\"{$type}\")");
    }
    // The template has five questions: the new ones are 6 to 13, and the block of text.
    foreach (range(6, 13) as $number) {
        $page->type("article[aria-label=\"Pregunta {$number}\"] input[id\$=\"-title\"]", "Pregunta nueva {$number}");
    }
    $page->type('article[aria-label="Bloque de texto"] textarea', 'Gracias por contestar.')
        ->click('article[aria-label="Pregunta 6"] button[role="checkbox"]')
        ->click('[aria-label="Subir la pregunta 6"]')
        ->click('[aria-label="Bajar la pregunta 5"]')
        ->click('[aria-label="Subir la pregunta 6"]')
        ->click('[aria-label="Duplicar la pregunta 13"]')
        ->click('section[aria-labelledby="agregar"] button:has-text("Agregar sección")')
        ->click('section[aria-labelledby="agregar"] button:has-text("Texto largo")')
        ->type('article[aria-label="Pregunta 15"] input[id$="-title"]', '¿Qué faltó?')
        ->click('button:has-text("Agregar regla: mostrar esta sección solo si…")')
        ->assertSee('Cambios sin guardar')
        ->click('button:has-text("Guardar")')
        ->waitForText('Encuesta guardada.')
        ->assertNoJavaScriptErrors();

    $definition = savedDefinition();
    [$first, $second] = $definition['sections'];
    $titles = array_column($first['questions'], 'title');

    expect($definition['sections'])->toHaveCount(2)
        ->and($first['questions'])->toHaveCount(15)
        ->and(array_column($first['questions'], 'type'))->toBe(['scale', 'matrix', 'single_choice', 'recommend', 'single_choice', 'long_text', 'multiple_choice', 'scale', 'matrix', 'recommend', 'short_text', 'long_text', 'yes_no', 'yes_no', 'info'])
        ->and($titles[4])->toBe('Pregunta nueva 6')
        ->and($first['questions'][4]['required'])->toBeTrue()
        ->and($titles[13])->toBe('Pregunta nueva 13')
        ->and($second['questions'][0]['title'])->toBe('¿Qué faltó?')
        ->and($second['visibleWhen'])->toEqual(['questionKey' => 'q_length01', 'equals' => 'Corta']);

    openPath($page, parse_url($page->url(), PHP_URL_PATH) ?: '/')
        ->assertValue('article[aria-label="Pregunta 5"] input[id$="-title"]', 'Pregunta nueva 6')
        ->assertSee('Mostrar esta sección solo si')
        ->assertDontSee('Cambios sin guardar');
});

it('saves a required field, the main question with its goal, and the bounds of a number', function (): void {
    $tenant = surveysPanel();
    $url = builderOfTemplate($tenant, 'training');

    visitPage('surveys/builder', $url)
        ->assertSee('Indicador principal')
        ->click('#f_course01-required')
        ->click('#main-question')
        ->click('[role="option"]:has-text("Pregunta 1 · Escala 1 a 5")')
        ->clear('#main-goal')
        ->type('#main-goal', '150')
        ->assertValue('#main-goal', '150')
        ->assertSee('La meta va de 0 a 100 % favorable.')
        ->assertAttribute('#main-goal', 'aria-invalid', 'true')
        ->clear('#main-goal')
        ->type('#main-goal', '80')
        ->assertDontSee('La meta va de 0 a 100 % favorable.')
        ->click('button:has-text("Guardar")')
        ->waitForText('Encuesta guardada.')
        ->assertNoJavaScriptErrors();

    $definition = savedDefinition();
    expect($definition['fields'][0]['required'])->toBeTrue()
        ->and($definition['fields'][1]['required'])->toBeFalse()
        ->and($definition['mainQuestionKey'])->toBe('q_content1')
        ->and($definition['goal'])->toBe(80);

    $identified = builderOfTemplate($tenant, 'exit', SurveyMode::Identified);
    visitPage('surveys/builder', $identified)
        ->click('section[aria-labelledby="agregar"] button:has-text("Número")')
        ->type('article[aria-label="Pregunta 5"] input[id$="-title"]', '¿Cuántos años trabajó aquí?')
        ->type('article[aria-label="Pregunta 5"] input[id$="-min"]', '0')
        ->type('article[aria-label="Pregunta 5"] input[id$="-max"]', '40')
        ->click('button:has-text("Guardar")')
        ->waitForText('Encuesta guardada.')
        ->assertNoJavaScriptErrors();

    $version = SurveyVersion::query()->findOrFail(basename($identified));
    $number = collect($version->definition['sections'][0]['questions'])->firstWhere('type', 'number');
    expect($number['min'])->toBe(0)->and($number['max'])->toBe(40);
});

it('paints each error of a save next to its question', function (): void {
    $url = builderOfTemplate(surveysPanel(), 'event');

    visitPage('surveys/builder', $url)
        ->click('section[aria-labelledby="agregar"] button:has-text("Sí o no")')
        ->click('button:has-text("Guardar")')
        ->waitForText('Escribe el texto.')
        ->assertAttribute('article[aria-label="Pregunta 5"]', 'aria-invalid', 'true')
        ->assertNoJavaScriptErrors();

    // Nothing was saved: the template keeps its four questions.
    expect(savedDefinition()['sections'][0]['questions'])->toHaveCount(4);
});

it('previews on a phone only the sections the rule shows for the answers given', function (): void {
    $url = builderOfTemplate(surveysPanel(), 'transport');

    visitPage('surveys/builder', $url, mobile: true)
        ->assertSee('Sección 1 de 1')
        ->assertScript('document.querySelectorAll(\'input[name="preview-section"]\').length', 0)
        ->click('label:has(input[name="preview-q_uses0001"][value="yes"])')
        ->assertSee('Sección 1 de 2')
        ->assertScript('document.querySelectorAll(\'input[name="preview-section"]\').length', 2)
        ->click('button:has-text("Siguiente")')
        ->assertSee('Sección 2 de 2')
        ->assertScript('document.activeElement?.tagName', 'H3')
        ->click('button:has-text("Atrás")')
        ->click('label:has(input[name="preview-q_uses0001"][value="no"])')
        ->assertSee('Sección 1 de 1')
        ->assertNoJavaScriptErrors();
});

it('opens a frozen version to read, with «Crear versión nueva»', function (): void {
    $url = builderOfTemplate(surveysPanel(), 'training');
    SurveyVersion::query()->update(['frozen_at' => now()]);

    visitPage('surveys/builder', $url)
        ->assertSee('Solo lectura')
        ->assertSee('Esta versión ya se lanzó y se lee, no se edita.')
        ->assertDontSee('Descartar cambios')
        ->assertDontSee('Agregar sección')
        ->assertScript('[...document.querySelectorAll("main input, main textarea")].every((field) => field.disabled || field.closest("[data-slot=preview-phone]") !== null)', true)
        ->click('button:has-text("Crear versión nueva")')
        ->waitForText('Versión nueva creada.')
        ->assertSee('Versión 2 · Borrador')
        ->assertNoJavaScriptErrors();

    expect(Survey::query()->sole()->versions()->count())->toBe(2);
});

it('takes the focus to the preview only when moving through it, never on a change in the editor', function (): void {
    $url = builderOfTemplate(surveysPanel(), 'transport');

    visitPage('surveys/builder', $url)
        ->click('button:has-text("Quitar regla")')
        ->click('button:has-text("Siguiente")')
        ->assertSee('Sección 2 de 2')
        ->assertScript('document.activeElement?.tagName', 'H3')
        ->click('button:has-text("Agregar regla: mostrar esta sección solo si…")')
        ->assertSee('Sección 1 de 1')
        ->assertScript('document.activeElement?.tagName === "H3"', false)
        ->assertNoJavaScriptErrors();
});

it('says so next to the section when an edit takes its rule away', function (): void {
    $url = builderOfTemplate(surveysPanel(), 'transport');

    visitPage('surveys/builder', $url)
        ->click('[aria-label="Subir la sección 2"]')
        ->assertSee('Se quitó la regla de la sección 1 porque su pregunta ya no está en una sección anterior.')
        ->assertNoJavaScriptErrors();
});

it('does not offer to move the first card up nor the last one down', function (): void {
    $url = builderOfTemplate(surveysPanel(), 'transport');
    $disabled = fn (string $label): string => "document.querySelector('[aria-label=\"{$label}\"]')?.disabled";

    visitPage('surveys/builder', $url)
        ->assertScript($disabled('Subir la pregunta 1'), true)
        ->assertScript($disabled('Bajar la pregunta 1'), false)
        ->assertScript($disabled('Bajar la pregunta 4'), true)
        ->assertScript($disabled('Subir la sección 1'), true)
        ->assertScript($disabled('Bajar la sección 1'), false)
        ->assertScript($disabled('Bajar la sección 2'), true)
        ->assertNoJavaScriptErrors();
});

it('asks before leaving with changes not saved: «Seguir editando» stays, «Descartar» goes, and a reload asks the browser', function (): void {
    // The trail folds «Encuestas» into «…» past three levels: the survey's own crumb is the way out on screen.
    $url = builderOfTemplate(surveysPanel(), 'transport');

    $page = visit($url)
        ->click('section[aria-labelledby="agregar"] button:has-text("Texto corto")')
        ->assertSee('Cambios sin guardar')
        ->assertScript("() => { const leaving = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(leaving); return leaving.defaultPrevented; }", true)
        ->click('nav[aria-label="Ruta"] a:has-text("Encuesta de prueba")')
        ->assertSee('¿Descartar los cambios?')
        ->click('Seguir editando')
        ->assertSee('Cambios sin guardar')
        ->assertPathIs($url)
        ->click('nav[aria-label="Ruta"] a:has-text("Encuesta de prueba")')
        ->click('[role="dialog"] button:has-text("Descartar")')
        ->assertPathIs(explode('/builder/', $url)[0])
        ->assertNoJavaScriptErrors();
});

it('leaves without asking once saved, and the save itself never asks', function (): void {
    $url = builderOfTemplate(surveysPanel(), 'transport');

    visit($url)
        ->click('section[aria-labelledby="agregar"] button:has-text("Sí o no")')
        ->type('article[aria-label="Pregunta 5"] input[id$="-title"]', '¿Llegó a tiempo?')
        ->click('button:has-text("Guardar")')
        ->waitForText('Encuesta guardada.')
        ->assertDontSee('¿Descartar los cambios?')
        ->assertScript("() => { const leaving = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(leaving); return leaving.defaultPrevented; }", false)
        ->click('nav[aria-label="Ruta"] a:has-text("Encuesta de prueba")')
        ->assertPathIs(explode('/builder/', $url)[0]);
});

it('masks in recordings what the preview and «Agregar a» draw of questions not saved yet', function (): void {
    $url = builderOfTemplate(surveysPanel(), 'transport');

    visit($url)
        ->assertScript("() => document.querySelector('section[aria-labelledby=\"vista-previa\"] h3')?.closest('.ph-mask') !== null", true)
        ->assertScript("() => document.getElementById('agregar')?.closest('.ph-mask') !== null", true);
});

/** Two clicks 40 ms apart on the button that reads `$text` (or whose aria-label does), as a quick double click. */
function doubleClick(string $text): string
{
    return "() => new Promise((done) => { const button = [...document.querySelectorAll('button')].find((each) => each.textContent.trim() === '{$text}' || each.getAttribute('aria-label') === '{$text}'); button.click(); setTimeout(() => { button.click(); done(true); }, 40); })";
}

it('makes one survey from a template on a double click, and opens it', function (): void {
    surveysPanel();

    $page = visit('/admin/acme/surveys');
    $page->script(doubleClick('Usar la plantilla Satisfacción de capacitación'));
    $page->waitForText('Versión 1 · Borrador')->assertNoJavaScriptErrors();

    expect(Survey::query()->count())->toBe(1);
});

it('creates one new version on a double click of «Crear versión nueva», and opens it', function (): void {
    $url = builderOfTemplate(surveysPanel(), 'training');
    SurveyVersion::query()->update(['frozen_at' => now()]);

    $page = visit($url);
    $page->script(doubleClick('Crear versión nueva'));
    $page->waitForText('Versión 2 · Borrador')->assertNoJavaScriptErrors();

    expect(Survey::query()->sole()->versions()->count())->toBe(2);
});
