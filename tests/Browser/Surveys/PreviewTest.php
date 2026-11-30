<?php

declare(strict_types=1);

use App\Modules\Surveys\Actions\CreateSurvey;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\SurveyVersion;

/**
 * The builder of an identified survey from the Capacitación template whose first section holds every type of question,
 * long enough to overflow any phone, and a second section after it.
 */
function longPreviewBuilder(): string
{
    surveysPanel();
    $owner = auth()->user() ?? throw new RuntimeException('Nobody is signed in.');
    $survey = resolve(CreateSurvey::class)->handle('Encuesta larga', SurveyMode::Identified, $owner->id, 'training');
    $version = $survey->versions()->sole();
    $definition = $version->definition;
    $labels = ['Totalmente en desacuerdo', 'Totalmente de acuerdo'];
    $definition['sections'][0]['questions'] = [
        ...$definition['sections'][0]['questions'],
        ['key' => 'q_multi001', 'type' => 'multiple_choice', 'title' => '¿Qué temas le sirvieron?', 'required' => false, 'options' => ['Seguridad', 'Calidad', 'Servicio'], 'allowOther' => true],
        ['key' => 'q_yesno001', 'type' => 'yes_no', 'title' => '¿Tomaría otro curso?', 'required' => true],
        ['key' => 'q_number01', 'type' => 'number', 'title' => '¿Cuántas horas duró?', 'required' => false, 'min' => 0, 'max' => 40],
        ['key' => 'q_date0001', 'type' => 'date', 'title' => '¿Cuándo lo tomó?', 'required' => false],
        ['key' => 'q_short001', 'type' => 'short_text', 'title' => '¿Quién se lo recomendó?', 'required' => false],
        ['key' => 'q_info0001', 'type' => 'info', 'title' => 'Gracias por llegar hasta aquí.', 'required' => false],
        ['key' => 'q_scale002', 'type' => 'scale', 'title' => 'Las instalaciones fueron adecuadas', 'required' => true, 'scaleLabels' => $labels],
        ['key' => 'q_matrix02', 'type' => 'matrix', 'title' => 'Sobre el material', 'required' => true, 'rows' => ['Era claro', 'Era suficiente'], 'scaleLabels' => $labels],
    ];
    $definition['sections'][] = ['key' => 's_after001', 'title' => 'Cierre', 'visibleWhen' => null, 'questions' => [
        ['key' => 'q_close001', 'type' => 'long_text', 'title' => '¿Algo más?', 'required' => false],
    ]];
    SurveyVersion::query()->whereKey($version->id)->update(['definition' => $definition]);

    return "/admin/acme/surveys/{$survey->id}/builder/{$version->id}";
}

/** A script that measures the phone of the preview against the window: what a test asserts of its frame. */
function phoneMeasures(): string
{
    return <<<'JS'
        () => {
            const phone = document.querySelector('[data-slot="preview-phone"]');
            const screen = document.querySelector('[data-slot="preview-screen"]');
            const next = [...phone.querySelectorAll('button')].find((button) => button.textContent.trim() === 'Siguiente');
            const frame = phone.getBoundingClientRect();
            const foot = next.getBoundingClientRect();
            return JSON.stringify({
                shorterThanTheWindow: frame.height <= window.innerHeight,
                scrollsInside: screen.scrollHeight > screen.clientHeight,
                footOutsideTheScroll: ! screen.contains(next),
                footAtTheBottom: foot.bottom <= frame.bottom && frame.bottom - foot.bottom < 40,
            });
        }
        JS;
}

it('keeps the phone of a long section within the window, scrolling inside its screen with its buttons at the foot', function (): void {
    $page = visitPage('surveys/builder', longPreviewBuilder());
    resizeTo($page, 1350, 900);
    $fits = '{"shorterThanTheWindow":true,"scrollsInside":true,"footOutsideTheScroll":true,"footAtTheBottom":true}';

    $inSight = '() => { const frame = document.querySelector(\'[data-slot="preview-phone"]\').getBoundingClientRect(); return frame.top >= 0 && frame.bottom <= window.innerHeight; }';

    // At the top of the page, and down among the questions of the editor, where the whole phone stays in sight.
    $page->assertScript(phoneMeasures(), $fits)
        ->assertScript('() => { window.scrollTo(0, 1500); return new Promise((done) => requestAnimationFrame(() => done(true))); }', true)
        ->assertScript(phoneMeasures(), $fits)
        ->assertScript($inSight, true)
        ->assertScript('() => { const screen = document.querySelector(\'[data-slot="preview-screen"]\'); screen.scrollTop = screen.scrollHeight; return true; }', true)
        ->assertScript(phoneMeasures(), $fits)
        ->assertNoJavaScriptErrors();
});

it('previews each type of question with the fields the person answers with', function (): void {
    $count = fn (string $selector): string => "document.querySelectorAll('[data-slot=\"preview-screen\"] {$selector}').length";

    visitPage('surveys/builder', longPreviewBuilder())
        ->assertScript($count('input[type="radio"][name="preview-q_content1"]'), 5)
        // The matrix: one row of five points per statement, named as it.
        ->assertScript($count('input[type="radio"][name="preview-q_teacher1-0"]'), 5)
        ->assertScript($count('input[type="radio"][name="preview-q_teacher1-2"]'), 5)
        ->assertSee('Explicó con claridad')
        // The recommendation: eleven cells from 0 to 10, two rows as on a phone.
        ->assertScript("[...document.querySelectorAll('[data-slot=\"preview-screen\"] input[name=\"preview-q_nps00001\"]')].map((input) => input.closest('label').textContent.trim()).join()", '0,1,2,3,4,5,6,7,8,9,10')
        ->assertScript("(() => { const cells = [...document.querySelectorAll('[data-slot=\"preview-screen\"] input[name=\"preview-q_nps00001\"]')].map((input) => input.closest('label').getBoundingClientRect().top); return cells[5] === cells[0] && cells[6] > cells[0]; })()", true)
        ->assertScript($count('input[type="checkbox"][name="preview-q_multi001"]'), 4)
        ->assertScript($count('input[type="radio"][name="preview-q_yesno001"]'), 2)
        ->assertScript($count('input#answer-preview-q_number01[inputmode="decimal"]'), 1)
        ->assertScript($count('input#answer-preview-q_date0001[type="date"]'), 1)
        ->assertScript($count('input#answer-preview-q_short001'), 1)
        ->assertScript($count('textarea#answer-preview-q_improve1'), 1)
        ->assertSee('Pregunta 4 · Obligatoria')
        ->assertNoJavaScriptErrors();
});

it('answers in the preview without sending anything, and stops at its ends', function (): void {
    $page = visitPage('surveys/builder', longPreviewBuilder());
    $page->click('[data-slot="preview-screen"] label:has(input[name="preview-q_nps00001"][value="9"])')
        ->assertScript('document.querySelector(\'[data-slot="preview-screen"] input[name="preview-q_nps00001"][value="9"]\').checked', true)
        ->assertSee('Su respuesta:')
        ->click('[data-slot="preview-screen"] label:has(input[name="preview-q_teacher1-1"][value="4"])')
        ->assertScript('document.querySelector(\'[data-slot="preview-screen"] input[name="preview-q_teacher1-1"][value="4"]\').checked', true)
        ->assertScript("[...document.querySelectorAll('[data-slot=\"preview-phone\"] button')].find((button) => button.textContent.trim() === 'Atrás').disabled", true)
        ->click('[data-slot="preview-phone"] button:has-text("Siguiente")')
        ->assertSee('Sección 2 de 2')
        ->assertScript("[...document.querySelectorAll('[data-slot=\"preview-phone\"] button')].find((button) => button.textContent.trim() === 'Enviar respuestas').disabled", true)
        ->assertDontSee('Cambios sin guardar')
        ->assertNoJavaScriptErrors();

    expect(SurveyVersion::query()->sole()->definition['sections'][0]['questions'])->toHaveCount(13);
});

it('shows the preview on a phone as the screen itself, without a phone drawn around it', function (bool $dark): void {
    visitPage('surveys/builder', longPreviewBuilder(), $dark, mobile: true)
        ->assertScript("getComputedStyle(document.querySelector('[data-slot=\"preview-phone\"]')).borderTopWidth", '1px')
        ->assertScript("(() => { const screen = document.querySelector('[data-slot=\"preview-screen\"]'); return screen.scrollHeight > screen.clientHeight && document.querySelector('[data-slot=\"preview-phone\"]').getBoundingClientRect().height <= window.innerHeight; })()", true)
        ->assertNoJavaScriptErrors();
})->with(['light' => false, 'dark' => true]);
