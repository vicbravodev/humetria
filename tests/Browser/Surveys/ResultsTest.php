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
    }

    visitPage('surveys/results', browserResultsUrl($survey, $application), mobile: $mobile)
        ->click('Área')
        ->assertSee('Favorable por área')
        ->assertSee('Producción')
        ->assertSee('Otros grupos')
        ->assertSee('Protegido')
        ->assertDontSee('Mantenimiento')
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
