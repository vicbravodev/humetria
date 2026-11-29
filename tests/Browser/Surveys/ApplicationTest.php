<?php

declare(strict_types=1);

use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Tenancy\Models\Tenant;

/*
 * One application of a survey, in the browser: the form of a new one and the page of one already made.
 */

/** A survey of acme made by its owner, with a version 1 whose fields are a required course and an optional instructor. */
function applicationReadySurvey(Tenant $tenant, string $mode = 'anonymous'): Survey
{
    $owner = auth()->user() ?? throw new RuntimeException('Nobody is signed in.');
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => $owner->id, 'name' => 'Satisfacción de capacitación', 'mode' => $mode]);
    SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => validSurveyDefinition('required-field')]);

    return $survey;
}

it('opens the form of a new application, by open link and by roster', function (bool $dark, bool $mobile): void {
    $survey = applicationReadySurvey(surveysPanel());

    visitPage('surveys/new-application', "/admin/acme/surveys/{$survey->id}/applications/create", $dark, $mobile)
        ->assertSee('Nueva aplicación')
        ->assertSee('Instructor (opcional)')
        ->assertSee('Mínimo de 5 por grupo.')
        ->click('Por plantilla')
        ->assertSee('A quién se invita')
        ->click('Por centro y área')
        ->assertSee('Centros de trabajo')
        ->assertNoJavaScriptErrors();
})->with([
    'light desktop' => [false, false],
    'dark mobile' => [true, true],
]);
