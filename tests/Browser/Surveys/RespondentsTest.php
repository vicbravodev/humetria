<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\IdentifiedResponse;

require_once __DIR__.'/../../Feature/Surveys/insights-helpers.php';

/*
 * The view by person of an identified application, in the browser: a list with two key answers each, searched on the
 * server, and every answer of one person in a sheet.
 */

it('lists who answered and opens every answer of one person', function (bool $dark, bool $mobile): void {
    $tenant = surveysPanel();
    $survey = insightsSurvey(SurveyMode::Identified, insightsDefinition([null, 50]), $tenant);
    $survey->update(['name' => 'Bienvenida a los 30 días']);
    $application = insightsApplication($survey, state: 'open');
    $application->update(['entry' => 'open_link', 'name' => 'Noviembre']);
    foreach (['Alejandra Cantú' => 10, 'Bruno Garza' => 6] as $name => $score) {
        IdentifiedResponse::factory()->named($name)->create(['tenant_id' => $tenant->id, 'application_id' => $application->id, 'answers' => ['q_nps00001' => $score, 'q_clarity1' => 4, 'q_notes001' => "Comentario de {$name}"]]);
    }

    visitPage('surveys/respondents', "/admin/acme/surveys/{$survey->id}/applications/{$application->id}/respondents", $dark, $mobile)
        ->assertSee('Noviembre · por persona')
        ->assertSee('Esta encuesta es identificada.')
        ->assertSee('Alejandra Cantú')
        ->assertSee('10 de 10')
        ->click('[aria-label="Ver respuestas de Bruno Garza"]')
        ->assertSee('Comentario de Bruno Garza')
        ->assertNoJavaScriptErrors();
})->with([
    'light desktop' => [false, false],
    'dark mobile' => [true, true],
]);

it('searches who answered by name on the server', function (): void {
    $tenant = surveysPanel();
    $survey = insightsSurvey(SurveyMode::Identified, insightsDefinition(), $tenant);
    $application = insightsApplication($survey, state: 'open');
    $application->update(['entry' => 'open_link']);
    foreach (['Alejandra Cantú', 'Bruno Garza'] as $name) {
        IdentifiedResponse::factory()->named($name)->create(['tenant_id' => $tenant->id, 'application_id' => $application->id, 'answers' => ['q_nps00001' => 8]]);
    }

    visitPage('surveys/respondents', "/admin/acme/surveys/{$survey->id}/applications/{$application->id}/respondents")
        ->type('[aria-label="Buscar por nombre"]', 'bruno')
        ->assertDontSee('Alejandra Cantú')
        ->assertSee('Bruno Garza')
        ->assertNoJavaScriptErrors();
});

it('goes from the results of an identified application to the view by person', function (): void {
    $tenant = surveysPanel();
    $survey = insightsSurvey(SurveyMode::Identified, insightsDefinition(), $tenant);
    $application = insightsApplication($survey, state: 'open');
    $application->update(['entry' => 'open_link']);
    IdentifiedResponse::factory()->named('Alejandra Cantú')->create(['tenant_id' => $tenant->id, 'application_id' => $application->id, 'answers' => ['q_nps00001' => 8]]);

    visitPage('surveys/results', "/admin/acme/surveys/{$survey->id}/applications/{$application->id}/results")
        ->click('Ver por persona')
        ->assertSee('Alejandra Cantú')
        ->assertNoJavaScriptErrors();
});

it('shows, by roster, who was invited and has not answered', function (bool $mobile): void {
    $tenant = surveysPanel();
    $survey = insightsSurvey(SurveyMode::Identified, insightsDefinition(), $tenant);
    $application = insightsApplication($survey, state: 'open');
    foreach (['Alejandra Cantú' => true, 'Diego Salinas' => false] as $name => $answered) {
        $employee = App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => $name]);
        App\Modules\Surveys\Models\Invitation::factory()->create(['tenant_id' => $tenant->id, 'application_id' => $application->id, 'employee_id' => $employee->id, 'answered' => $answered]);
        if ($answered) {
            IdentifiedResponse::factory()->create(['tenant_id' => $tenant->id, 'application_id' => $application->id, 'employee_id' => $employee->id, 'answers' => ['q_nps00001' => 9]]);
        }
    }

    visitPage('surveys/respondents', "/admin/acme/surveys/{$survey->id}/applications/{$application->id}/respondents", mobile: $mobile)
        ->assertSee('Alejandra Cantú')
        ->click('a[href$="show=pending"]')
        ->assertSee('Diego Salinas')
        ->assertSee('no ha contestado')
        ->assertDontSee('Alejandra Cantú')
        ->assertNoJavaScriptErrors();
})->with(['desktop' => [false], 'mobile' => [true]]);
