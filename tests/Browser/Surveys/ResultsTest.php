<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;

require_once __DIR__.'/../../Feature/Surveys/insights-helpers.php';

/*
 * The results of an application of a survey, in the browser: a closed anonymous one with its summary, findings, matrix and
 * detail; one still open shows only that its results open when it closes.
 */

/** A course evaluation of acme with its goal of +50, and an application with thirty responses that move with the recommendation. */
function browserResults(string $state = 'closed', SurveyMode $mode = SurveyMode::Anonymous): array
{
    $tenant = surveysPanel();
    $survey = insightsSurvey($mode, insightsDefinition([null, 50]), $tenant);
    $survey->update(['name' => 'Satisfacción de capacitación']);
    $application = insightsApplication($survey, state: $state, fields: ['f_teacher1' => 'Laura Pérez']);
    $application->update(['name' => 'Inducción de seguridad · noviembre']);
    insightsResponses($application);
    AnonymousComment::factory()->count(12)->sequence(fn ($sequence) => ['body' => "Comentario {$sequence->index}"])
        ->create(['tenant_id' => $tenant->id, 'application_id' => $application->id, 'question_key' => 'q_notes001']);

    return [$survey, $application];
}

function browserResultsUrl(Survey $survey, Application $application): string
{
    return "/admin/acme/surveys/{$survey->id}/applications/{$application->id}/results";
}

it('shows the results of a closed anonymous application', function (bool $dark, bool $mobile): void {
    [$survey, $application] = browserResults();

    visitPage('surveys/results', browserResultsUrl($survey, $application), $dark, $mobile)
        ->assertSee('Inducción de seguridad · noviembre')
        ->assertSee('Participación')
        ->assertSee('Lo que dicen los datos')
        ->assertSee('Lo que distingue')
        ->assertSee('Qué atender primero')
        ->assertSee('Mejorar primero')
        ->assertSee('Detalle por pregunta')
        ->assertSee('Cómo se arma este reporte')
        ->assertAttribute('a:has-text("Descargar CSV")', 'href', "/admin/acme/surveys/{$survey->id}/applications/{$application->id}/export")
        ->assertNoJavaScriptErrors();
})->with([
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
]);

it('says the results of an open anonymous application open when it closes', function (bool $dark, bool $mobile): void {
    [$survey, $application] = browserResults('open');

    visitPage('surveys/results', browserResultsUrl($survey, $application), $dark, $mobile)
        ->assertSee('Los resultados se abren al cerrar')
        ->assertDontSee('Lo que dicen los datos')
        ->assertDontSee('Descargar CSV')
        ->assertNoJavaScriptErrors();
})->with([
    'light desktop' => [false, false],
    'dark mobile' => [true, true],
]);

it('cuts the detail by area, one cut at a time, and protects the small groups', function (bool $mobile): void {
    $tenant = surveysPanel();
    $survey = insightsSurvey(SurveyMode::Anonymous, insightsDefinition([null, 50]), $tenant);
    $application = insightsApplication($survey);
    foreach ([['Producción', 12, 5], ['Almacén', 10, 2], ['Mantenimiento', 3, 4]] as [$name, $times, $clarity]) {
        $area = App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $tenant->id, 'name' => $name]);
        insightsAnswer($application, $times, ['q_nps00001' => 8, 'q_clarity1' => $clarity, 'q_useful01' => 4], ['area_id' => $area->id]);
        App\Modules\Surveys\Models\Invitation::factory()->count($times)->create(['tenant_id' => $tenant->id, 'application_id' => $application->id, 'area_id' => $area->id, 'answered' => true]);
    }
    insightsAnswer($application, 2, ['q_nps00001' => 8, 'q_clarity1' => 4]);
    App\Modules\Surveys\Models\Invitation::factory()->count(2)->create(['tenant_id' => $tenant->id, 'application_id' => $application->id, 'area_id' => null, 'answered' => true]);

    visitPage('surveys/results', browserResultsUrl($survey, $application), mobile: $mobile)
        ->click('Área')
        ->assertSee('Favorable por área')
        ->assertSee('Producción')
        ->assertSee('Mantenimiento')
        ->assertSee('Protegido')
        ->assertSee('Otros grupos')
        ->assertNoJavaScriptErrors();
})->with(['desktop' => [false], 'mobile' => [true]]);

it('reads the comments ten at a time, in alphabetical order', function (): void {
    [$survey, $application] = browserResults();

    visitPage('surveys/results', browserResultsUrl($survey, $application))
        ->assertSee('12 comentarios de toda la aplicación, en orden alfabético')
        ->assertSee('Comentario 10')
        ->assertDontSee('Comentario 9')
        ->click('Siguientes')
        ->assertSee('Comentario 9')
        ->assertDontSee('Comentario 10')
        ->assertNoJavaScriptErrors();
});

/** Two closed courses of Laura Pérez and one of Ricardo Treviño, of acme. */
function browserPool(): Survey
{
    $tenant = surveysPanel();
    $survey = insightsSurvey(SurveyMode::Anonymous, insightsDefinition([null, 50]), $tenant);
    $survey->update(['name' => 'Satisfacción de capacitación']);
    foreach ([[40, 'Laura Pérez', 'Seguridad en almacén', [12, 6, 12]], [5, 'Laura Pérez', 'Inducción de seguridad', [18, 6, 6]], [10, 'Ricardo Treviño', 'Montacargas', [6, 6, 18]]] as [$daysAgo, $teacher, $name, [$promoters, $passives, $detractors]]) {
        $application = insightsApplication($survey, daysAgo: $daysAgo, fields: ['f_teacher1' => $teacher]);
        $application->update(['name' => $name]);
        insightsResponses($application, $promoters, $passives, $detractors);
    }

    return $survey;
}

it('sums the applications of one instructor, with the index application by application', function (bool $dark, bool $mobile): void {
    $survey = browserPool();

    visitPage('surveys/results', "/admin/acme/surveys/{$survey->id}/results?field=f_teacher1&value=Laura+P%C3%A9rez", $dark, $mobile)
        ->assertSee('Resultados sumados')
        ->assertSee('Se suman 2 aplicaciones con resultados de Laura Pérez')
        ->assertSee('Índice de recomendación, aplicación por aplicación')
        ->assertSee('60 respuestas · 2 de 2 aplicaciones')
        ->assertSee('Brecha')
        ->assertSee('Detalle por pregunta')
        ->assertAttribute('a:has-text("Descargar CSV")', 'href', "/admin/acme/surveys/{$survey->id}/export?field=f_teacher1&value=Laura+P%C3%A9rez")
        ->assertNoJavaScriptErrors();
})->with([
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
]);

it('goes from the results of an application to the sum of its instructor, and to another one', function (): void {
    $survey = browserPool();
    $application = $survey->applications()->where('name', 'Inducción de seguridad')->sole();

    visitPage('surveys/results', browserResultsUrl($survey, $application))
        ->click('Comparar con otras aplicaciones')
        ->assertSee('Se suman 2 aplicaciones con resultados de Laura Pérez')
        ->click('#pool-value')
        ->click('Ricardo Treviño')
        ->assertSee('Se suma 1 aplicación con resultados de Ricardo Treviño')
        ->click('Quitar filtro')
        ->assertSee('Elige un campo y un valor')
        ->assertNoJavaScriptErrors();
});

/** The texts drawn inside the charts' SVGs that render smaller than 12 px, by their words. */
function tinyChartTexts(): string
{
    return <<<'JS'
        () => Array.from(document.querySelectorAll('svg[role="img"]')).flatMap((svg) => {
            const scale = svg.getBoundingClientRect().width / svg.viewBox.baseVal.width;

            return Array.from(svg.querySelectorAll('text'))
                .filter((text) => getComputedStyle(text).display !== 'none' && text.getBoundingClientRect().width > 0)
                .filter((text) => parseFloat(getComputedStyle(text).fontSize) * scale < 12)
                .map((text) => text.textContent.trim());
        }).join(' | ')
        JS;
}

it('draws no chart text under 12 px on a phone: the boxes and the list carry the names', function (bool $pool): void {
    if ($pool) {
        $survey = browserPool();
        $url = "/admin/acme/surveys/{$survey->id}/results?field=f_teacher1&value=Laura+P%C3%A9rez";
    } else {
        [$survey, $application] = browserResults();
        $url = browserResultsUrl($survey, $application);
    }

    visitPage('surveys/results', $url, mobile: true)
        ->assertSee('Mejorar primero')
        ->assertScript(tinyChartTexts(), '');
})->with(['an application' => [false], 'a sum, with its trend' => [true]]);

it('draws no chart text under 12 px on a tablet or a desk either', function (int $width): void {
    $survey = browserPool();

    visitPage('surveys/results', "/admin/acme/surveys/{$survey->id}/results?field=f_teacher1&value=Laura+P%C3%A9rez")
        ->resize($width, 900)
        ->assertSee('Mejorar primero')
        ->assertScript(tinyChartTexts(), '');
})->with([768, 1024, 1350, 2000]);

it('warns, with no minimum per group, and promises no protection anywhere', function (bool $pool): void {
    $tenant = surveysPanel();
    $survey = insightsSurvey(SurveyMode::Anonymous, insightsDefinition([null, 50]), $tenant);
    foreach ([40, 5] as $daysAgo) {
        $application = insightsApplication($survey, daysAgo: $daysAgo, minGroup: 1, fields: ['f_teacher1' => 'Laura Pérez']);
        $area = App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $tenant->id, 'name' => "Área {$daysAgo}"]);
        insightsAnswer($application, 3, ['q_nps00001' => 9, 'q_clarity1' => 4], ['area_id' => $area->id]);
    }
    $url = $pool
        ? "/admin/acme/surveys/{$survey->id}/results?field=f_teacher1&value=Laura+P%C3%A9rez"
        : browserResultsUrl($survey, $application).'?cut=area';

    $page = visitPage('surveys/results', $url)->assertSee('Tu empresa no fijó un mínimo de personas por grupo: el resultado de un grupo muy pequeño podría permitir identificar respuestas.')->assertNoJavaScriptErrors();
    foreach (['llegaron a su mínimo', 'nunca descubre', 'sale protegido', 'o más personas', 'Grupos de 1'] as $promise) {
        $page->assertDontSee($promise);
    }
})->with(['an application cut by area' => [false], 'a sum' => [true]]);

/** The widths a results page is read at: a phone, a tablet, a narrow desk, a desk and a wide screen. */
const RESULTS_WIDTHS = [375, 768, 1024, 1350, 2000];

/** Opens the results of a closed application at `$width`, settled on «Qué atender primero». */
function resultsAtWidth(int $width): mixed
{
    [$survey, $application] = browserResults();

    return visitPage('surveys/results', browserResultsUrl($survey, $application), mobile: $width === 375)
        ->resize($width, 900)
        ->assertSee('Mejorar primero');
}

it('keeps each line of a legend inside its row', function (int $width): void {
    resultsAtWidth($width)->assertScript(<<<'JS'
        () => [...document.querySelectorAll('main li:not(nav li)')]
            .filter((li) => li.scrollWidth > li.clientWidth + 1)
            .map((li) => li.textContent.trim())
            .join(' | ')
        JS, '');
})->with(RESULTS_WIDTHS);

it('keeps the badge of the main question inside its card', function (int $width): void {
    resultsAtWidth($width)->assertScript(<<<'JS'
        () => [...document.querySelectorAll('main .card [data-slot="badge"]')]
            .filter((badge) => {
                const card = badge.closest('.card').getBoundingClientRect();
                const box = badge.getBoundingClientRect();

                return box.right > card.right + 1 || box.left < card.left - 1;
            })
            .map((badge) => badge.textContent.trim())
            .join(' | ')
        JS, '');
})->with(RESULTS_WIDTHS);

it('never breaks a percentage across two lines', function (int $width): void {
    resultsAtWidth($width)->assertScript(<<<'JS'
        () => [...document.querySelectorAll('main span, main strong')]
            .filter((element) => /^-?\d+ %$/.test(element.textContent.trim()))
            .filter((element) => {
                const range = document.createRange();
                range.selectNodeContents(element);

                return new Set([...range.getClientRects()].map((rect) => Math.round(rect.top))).size > 1;
            })
            .map((element) => element.textContent.trim())
            .join(' | ')
        JS, '');
})->with(RESULTS_WIDTHS);

it('gives the text of each finding a full line when the card is narrow', function (int $width): void {
    resultsAtWidth($width)->assertScript(<<<'JS'
        () => [...document.querySelectorAll('section[aria-labelledby="hallazgos"] li > div:last-child')]
            .filter((text) => text.getBoundingClientRect().width < 240)
            .map((text) => text.textContent.trim().slice(0, 40))
            .join(' | ')
        JS, '');
})->with(RESULTS_WIDTHS);

it('draws every tone of a distribution at 3:1 against its card, in light and in dark', function (bool $dark): void {
    [$survey, $application] = browserResults();

    visitPage('surveys/results', browserResultsUrl($survey, $application), $dark)
        ->assertSee('Detalle por pregunta')
        ->assertScript(<<<'JS'
            () => {
                const canvas = document.createElement('canvas');
                canvas.width = canvas.height = 1;
                const context = canvas.getContext('2d', { willReadFrequently: true });
                const rgb = (color) => {
                    context.clearRect(0, 0, 1, 1);
                    context.fillStyle = color;
                    context.fillRect(0, 0, 1, 1);

                    return [...context.getImageData(0, 0, 1, 1).data].slice(0, 3);
                };
                const luminance = (color) => {
                    const [r, g, b] = rgb(color).map((value) => value / 255).map((value) => (value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4));

                    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
                };
                const ratio = (a, b) => {
                    const [light, dark] = [luminance(a), luminance(b)].sort((x, y) => y - x);

                    return (light + 0.05) / (dark + 0.05);
                };
                const tones = [...document.querySelectorAll('main .card div[role="img"] > span, main .card li > span[aria-hidden].rounded-mark')];

                return [...new Set(tones
                    .filter((tone) => ratio(getComputedStyle(tone).backgroundColor, getComputedStyle(tone.closest('.card')).backgroundColor) < 3)
                    .map((tone) => tone.className))].join(' | ');
            }
            JS, '');
})->with(['light' => [false], 'dark' => [true]]);

it('keeps every point of «Qué atender primero» inside the frame and clear of the names of the quadrants', function (int $width): void {
    [$survey, $application] = browserResults();

    visitPage('surveys/results', browserResultsUrl($survey, $application))
        ->resize($width, 900)
        ->assertSee('Mejorar primero')
        ->assertScript(<<<'JS'
            () => {
                const svg = document.querySelector('svg[aria-labelledby="matriz-titulo matriz-desc"]');
                const frame = svg.querySelector('rect.fill-none').getBoundingClientRect();
                const names = [...svg.querySelectorAll('g.font-semibold text')].map((text) => text.getBoundingClientRect());
                const overlaps = (a, b) => a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom;
                const found = [];
                for (const circle of svg.querySelectorAll('circle')) {
                    const dot = circle.getBoundingClientRect();
                    const label = circle.nextElementSibling;
                    if (dot.left <= frame.left || dot.right >= frame.right || dot.top <= frame.top || dot.bottom >= frame.bottom) found.push('on the frame: ' + label.textContent);
                    if (names.some((name) => overlaps(name, label.getBoundingClientRect()) || overlaps(name, dot))) found.push('over a quadrant: ' + label.textContent);
                }

                return found.join(' | ');
            }
            JS, '');
})->with([1024, 1350, 2000]);
