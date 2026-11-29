<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyShare;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Tenancy\Actions\GrantModule;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;

/** The panel of acme with Encuestas, its owner signed in; returns the company. */
function surveysPanel(): Tenant
{
    signInToPanel(User::factory()->create(['name' => 'Laura Garza']));
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    resolve(GrantModule::class)->handle($tenant, 'custom_surveys', 'Piloto de encuestas', null, superadmin());
    workIn($tenant->refresh());

    return $tenant;
}

/** A survey of acme made by its owner, with a frozen version 1 that has two applications and a draft version 2. */
function surveyWithApplications(Tenant $tenant): Survey
{
    $owner = auth()->user() ?? throw new RuntimeException('Nobody is signed in.');
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => $owner->id, 'name' => 'Satisfacción de capacitación']);
    $first = SurveyVersion::factory()->frozen()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => validSurveyDefinition()]);
    SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'number' => 2, 'definition' => validSurveyDefinition()]);
    Application::factory()->open()->openLink()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'version_id' => $first->id, 'name' => 'Seguridad en almacén · Monterrey']);
    Application::factory()->closed()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'version_id' => $first->id, 'name' => 'Primeros auxilios · Saltillo']);
    $viewer = memberOf($tenant, TenantRole::Viewer);
    $viewer->update(['name' => 'Ana Villarreal']);
    SurveyShare::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'user_id' => $viewer->id]);

    return $survey;
}

it('starts an empty list with the templates of Humetria', function (bool $dark, bool $mobile): void {
    surveysPanel();

    visitPage('surveys/index', '/admin/acme/surveys', $dark, $mobile)
        ->assertSee('Aún no hay encuestas')
        ->assertSee('Empieza con una plantilla')
        ->assertSee('Satisfacción de capacitación')
        ->assertNoJavaScriptErrors();
})->with([
    'light desktop' => [false, false],
    'dark mobile' => [true, true],
]);

it('lists the surveys, a table on a desk and a list on a phone', function (bool $dark, bool $mobile): void {
    surveyWithApplications(surveysPanel());

    visitPage('surveys/index', '/admin/acme/surveys', $dark, $mobile)
        ->assertSee('Satisfacción de capacitación')
        ->assertSee('Versión 2 · Borrador')
        ->assertSee('1 abierta')
        ->assertSee($mobile ? 'creada por ti' : 'Compartida con 1')
        ->assertNoJavaScriptErrors();
})->with([
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
]);

it('shows a survey with its applications, versions and who sees it', function (bool $dark, bool $mobile): void {
    $survey = surveyWithApplications(surveysPanel());

    visitPage('surveys/show', "/admin/acme/surveys/{$survey->id}", $dark, $mobile)
        ->assertSee('Encuesta anónima')
        ->assertSee('Seguridad en almacén · Monterrey')
        ->assertSee('Primeros auxilios · Saltillo')
        ->assertSee('Versión 2')
        ->assertSee('Ana Villarreal')
        ->assertNoJavaScriptErrors();
})->with([
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
]);

it('shares a survey from its detail and stops sharing it', function (): void {
    $tenant = surveysPanel();
    $survey = surveyWithApplications($tenant);
    memberOf($tenant, TenantRole::Hr)->update(['name' => 'Diana Ramírez']);

    $page = visitPage('surveys/show', "/admin/acme/surveys/{$survey->id}?share=1")
        ->assertSee('Compartir «Satisfacción de capacitación»')
        ->click('#share-member')
        ->type('[role="combobox"]', 'Diana')
        ->click('[role="option"]')
        ->waitForText('Encuesta compartida.');

    expect($survey->shares()->count())->toBe(2);

    $page->click('[aria-label="Quitar a Ana Villarreal"]')
        ->waitForText('Dejaste de compartir la encuesta.')
        ->assertNoJavaScriptErrors();

    expect($survey->shares()->count())->toBe(1);
});
