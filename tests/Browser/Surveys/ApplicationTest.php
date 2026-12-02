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
    $definition = validSurveyDefinition('required-field');
    if ($mode === 'identified') {
        $definition = [...validSurveyDefinition('identified-every-extra'), 'fields' => $definition['fields']];
    }
    SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => $definition]);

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
        ->assertSee('Los recordatorios salen por el mismo canal que su invitación, solo a quien no ha contestado.')
        ->click('Por centro y área')
        ->assertSee('Centros de trabajo')
        ->assertNoJavaScriptErrors();
})->with([
    'light desktop' => [false, false],
    'dark mobile' => [true, true],
]);

/** An open application of `$survey`, from yesterday to tomorrow, by `$entry`, with its course written in. */
function openApplicationOf(Survey $survey, string $entry): App\Modules\Surveys\Models\Application
{
    $factory = App\Modules\Surveys\Models\Application::factory()->open();

    return ($entry === 'open_link' ? $factory->openLink() : $factory->roster())->create([
        'tenant_id' => $survey->tenant_id,
        'survey_id' => $survey->id,
        'version_id' => $survey->versions()->sole()->id,
        'name' => 'Seguridad en almacén · Monterrey',
        'field_values' => ['f_course01' => 'Montacargas'],
        'opens_on' => App\Modules\Surveys\Support\SurveyClock::today()->subDay()->toDateString(),
        'closes_on' => App\Modules\Surveys\Support\SurveyClock::today()->addDay()->toDateString(),
        'expected_count' => 30,
    ]);
}

it('shows an application with its counts, its notices and, by open link, its QR', function (string $mode, string $entry, array $seen, bool $dark, bool $mobile): void {
    $tenant = surveysPanel();
    $survey = applicationReadySurvey($tenant, $mode);
    $application = openApplicationOf($survey, $entry);
    if ($entry === 'roster') {
        App\Modules\Surveys\Models\Invitation::factory()->count(3)->create(['tenant_id' => $tenant->id, 'application_id' => $application->id]);
        App\Modules\Surveys\Models\Invitation::factory()->count(2)->answered()->create(['tenant_id' => $tenant->id, 'application_id' => $application->id]);
        App\Modules\Messaging\Models\Delivery::factory()->mail()->count(6)->create(['tenant_id' => $tenant->id, 'invitation_type' => App\Modules\Messaging\Data\InvitationReference::SURVEY_INVITATION_ANONYMOUS, 'source_type' => App\Modules\Messaging\Data\InvitationReference::SURVEY_APPLICATION, 'source_id' => $application->id]);
    }

    $page = visitPage('surveys/application', "/admin/acme/surveys/{$survey->id}/applications/{$application->id}", $dark, $mobile)
        ->assertSee('Seguridad en almacén · Monterrey')
        ->assertSee('Curso: Montacargas');
    foreach ($seen as $text) {
        $page->assertSee($text);
    }
    $page->assertNoJavaScriptErrors();
})->with([
    'anonymous open link' => ['anonymous', 'open_link', ['Con enlace abierto alguien puede contestar más de una vez.', 'de 30 esperadas', 'Día 2 de 3', 'Enlace y QR', 'Modo tableta']],
    'identified open link' => ['identified', 'open_link', ['Humetria no verifica el nombre que escriben.', 'Ver por persona']],
    'anonymous roster' => ['anonymous', 'roster', ['2 de 5 contestaron', 'nunca quiénes', 'Alcance por canal']],
])->with([
    'light desktop' => [false, false],
    'dark mobile' => [true, true],
]);

it('links an application to its results once they can be read, and an identified one to its view by person', function (string $mode, string $state, array $links): void {
    $tenant = surveysPanel();
    $survey = applicationReadySurvey($tenant, $mode);
    $application = openApplicationOf($survey, 'open_link');
    $application->update(['status' => $state]);

    $page = visitPage('surveys/application', "/admin/acme/surveys/{$survey->id}/applications/{$application->id}");
    foreach ($links as $text => $path) {
        $page->assertAttribute("#resultados ~ div a:has-text(\"{$text}\")", 'href', "/admin/acme/surveys/{$survey->id}/applications/{$application->id}/{$path}");
    }
    $page->assertNoJavaScriptErrors();
})->with([
    'anonymous closed' => ['anonymous', 'closed', ['Ver resultados' => 'results']],
    'identified open' => ['identified', 'open', ['Ver resultados' => 'results', 'Ver por persona' => 'respondents']],
]);

it('keeps the results of an open anonymous application disabled until it closes', function (): void {
    $tenant = surveysPanel();
    $survey = applicationReadySurvey($tenant);
    $application = openApplicationOf($survey, 'open_link');

    visitPage('surveys/application', "/admin/acme/surveys/{$survey->id}/applications/{$application->id}")
        ->assertSee('los resultados se abren cuando la aplicación cierra')
        ->assertPresent('#resultados ~ div button[disabled]:has-text("Ver resultados")')
        ->assertMissing('#resultados ~ div a')
        ->assertNoJavaScriptErrors();
});

it('makes an application with its fields offered from earlier ones, launches it and shows its QR', function (): void {
    $tenant = surveysPanel();
    $survey = applicationReadySurvey($tenant);
    App\Modules\Surveys\Models\Application::factory()->closed()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'version_id' => $survey->versions()->sole()->id, 'field_values' => ['f_course01' => 'Montacargas']]);

    visitPage('surveys/new-application', "/admin/acme/surveys/{$survey->id}/applications/create")
        ->fill('#app-name', 'Montacargas · 3 dic')
        ->fill('#app-expected', '20')
        ->click('#field-f_course01')
        ->type('[role="combobox"][aria-controls="field-f_course01-options"]', 'monta')
        ->click('#field-f_course01-options [role="option"]:has-text("Montacargas")')
        ->click('#field-f_teacher1')
        ->type('[role="combobox"][aria-controls="field-f_teacher1-options"]', 'Laura Pérez')
        ->click('#field-f_teacher1-options [role="option"]:has-text("Agregar «Laura Pérez»")')
        ->click('Lanzar aplicación')
        ->assertSee('Aplicación abierta.')
        ->assertSee('Montacargas · 3 dic')
        ->assertSee('Instructor: Laura Pérez')
        ->assertSee('de 20 esperadas')
        ->assertSee('Enlace y QR')
        ->assertPresent('img[alt="Código QR de Montacargas · 3 dic"]')
        ->assertNoJavaScriptErrors();

    $made = App\Modules\Surveys\Models\Application::query()->where('name', 'Montacargas · 3 dic')->sole();
    expect($made->field_values)->toBe(['f_course01' => 'Montacargas', 'f_teacher1' => 'Laura Pérez'])->and($made->status->value)->toBe('open');
});

it('extends, reminds and closes an application from its page', function (): void {
    $tenant = surveysPanel();
    $survey = applicationReadySurvey($tenant);
    $application = openApplicationOf($survey, 'roster');
    App\Modules\Surveys\Models\Invitation::factory()->count(5)->create(['tenant_id' => $tenant->id, 'application_id' => $application->id]);
    $later = App\Modules\Surveys\Support\SurveyClock::today()->addDays(5);

    $page = visitPage('surveys/application', "/admin/acme/surveys/{$survey->id}/applications/{$application->id}")
        ->click('Extender cierre')
        ->assertSee('¿Hasta qué día?')
        ->fill('#extend-closes-on', $later->format('d/m/Y'))
        ->click('Guardar fecha')
        ->assertSee('Fecha de cierre extendida.')
        ->click('Enviar recordatorio')
        ->click('[role="dialog"] button[type="submit"]:has-text("Enviar recordatorio")')
        ->assertSee('Recordatorio en camino a 5 personas.')
        ->click('Cerrar ahora')
        ->click('[role="dialog"] button[type="submit"]:has-text("Cerrar aplicación")')
        ->assertSee('Aplicación cerrada.')
        ->assertDontSee('Extender cierre')
        ->assertNoJavaScriptErrors();

    expect($application->refresh()->status->value)->toBe('closed')->and($application->closes_on->toDateString())->toBe($later->toDateString());
});

it('launches a draft from its page, and only then shows its QR', function (): void {
    $tenant = surveysPanel();
    $survey = applicationReadySurvey($tenant);
    $draft = App\Modules\Surveys\Models\Application::factory()->openLink()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'version_id' => $survey->versions()->sole()->id, 'name' => 'Borrador de prueba', 'field_values' => ['f_course01' => 'Montacargas'], 'opens_on' => App\Modules\Surveys\Support\SurveyClock::today()->toDateString(), 'closes_on' => App\Modules\Surveys\Support\SurveyClock::today()->addDays(2)->toDateString()]);

    visitPage('surveys/application', "/admin/acme/surveys/{$survey->id}/applications/{$draft->id}")
        ->assertSee('Borrador')
        ->assertDontSee('Enlace y QR')
        ->click('Lanzar aplicación')
        ->click('[role="dialog"] button[type="submit"]:has-text("Lanzar")')
        ->assertSee('Aplicación abierta.')
        ->assertSee('Enlace y QR')
        ->assertNoJavaScriptErrors();
});

it('never launches on Enter: only its buttons send the form', function (): void {
    $survey = applicationReadySurvey(surveysPanel());
    // With no field required, a send would go through: only a launch on Enter could make one.
    $survey->versions()->sole()->update(['definition' => validSurveyDefinition()]);

    $page = visitPage('surveys/new-application', "/admin/acme/surveys/{$survey->id}/applications/create");
    // Enter sends a form by clicking its default button or by a submit nobody stops, both at once, as the key goes down:
    // counting them leaves nothing to wait for.
    $page->script('() => { window.sent = 0; document.addEventListener("click", () => window.sent++, true); window.addEventListener("submit", (event) => { if (! event.defaultPrevented) window.sent++; }); }');

    $page->fill('#app-name', 'Montacargas')
        ->keys('#app-name', 'Enter')
        ->fill('#app-expected', '20')
        ->keys('#app-expected', 'Enter')
        ->assertScript('window.sent', 0)
        ->assertSee('Nueva aplicación')
        ->assertNoJavaScriptErrors();

    expect(App\Modules\Surveys\Models\Application::query()->count())->toBe(0);
});

it('says how many people a roster invites, the whole company or the chosen center', function (): void {
    $tenant = surveysPanel();
    $survey = applicationReadySurvey($tenant);
    $center = App\Modules\Tenancy\Models\WorkCenter::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Planta Apodaca']);
    App\Modules\Organization\Models\Employee::factory()->count(3)->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id]);
    $everyone = count(resolve(App\Modules\Surveys\Support\ApplicationAudience::class)->people([]));
    $label = fn (int $n): string => $n === 1 ? '1 persona' : "{$n} personas";

    visitPage('surveys/new-application', "/admin/acme/surveys/{$survey->id}/applications/create")
        ->click('Por plantilla')
        ->assertSee("{$label($everyone)} activas en Organización.")
        ->assertSee("Lanzar e invitar a {$label($everyone)}")
        ->click('Por centro y área')
        ->assertSee('Lanzar e invitar')
        ->click('#audience-center')
        ->type('[role="combobox"][aria-controls="audience-center-options"]', 'Apodaca')
        ->click('#audience-center-options [role="option"]:has-text("Planta Apodaca")')
        ->assertSee('Lanzar e invitar a 3 personas')
        ->assertNoJavaScriptErrors();
});

it('changes a draft in its filled-in form, and deletes another', function (): void {
    $tenant = surveysPanel();
    $survey = applicationReadySurvey($tenant);
    $today = App\Modules\Surveys\Support\SurveyClock::today();
    $make = fn (string $name) => App\Modules\Surveys\Models\Application::factory()->openLink()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'version_id' => $survey->versions()->sole()->id, 'name' => $name, 'field_values' => ['f_course01' => 'Montacargas'], 'opens_on' => $today->toDateString(), 'closes_on' => $today->addDays(2)->toDateString()]);
    $draft = $make('Borrador a cambiar');
    $other = $make('Borrador a borrar');

    visitPage('surveys/application', "/admin/acme/surveys/{$survey->id}/applications/{$draft->id}")
        ->click('Editar')
        ->assertSee('Editar borrador')
        ->assertValue('#app-name', 'Borrador a cambiar')
        ->assertSee('Montacargas')
        ->fill('#app-name', 'Borrador cambiado')
        ->click('Guardar borrador')
        ->assertSee('Borrador guardado.')
        ->assertSee('Borrador cambiado')
        ->assertNoJavaScriptErrors();

    visitPage('surveys/application', "/admin/acme/surveys/{$survey->id}/applications/{$other->id}")
        ->click('Eliminar borrador')
        ->click('[role="dialog"] button[type="submit"]:has-text("Eliminar borrador")')
        ->assertSee('Borrador eliminado.')
        ->assertSee('Satisfacción de capacitación')
        ->assertNoJavaScriptErrors();

    expect($draft->refresh()->name)->toBe('Borrador cambiado')
        ->and(App\Modules\Surveys\Models\Application::query()->whereKey($other->id)->exists())->toBeFalse();
});

it('opens the form of a draft, light and dark, on a desk and a phone', function (bool $dark, bool $mobile): void {
    $tenant = surveysPanel();
    $survey = applicationReadySurvey($tenant);
    $draft = App\Modules\Surveys\Models\Application::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'version_id' => $survey->versions()->sole()->id, 'name' => 'Inducción', 'opens_on' => App\Modules\Surveys\Support\SurveyClock::today()->toDateString(), 'closes_on' => App\Modules\Surveys\Support\SurveyClock::today()->addDay()->toDateString()]);

    visitPage('surveys/new-application', "/admin/acme/surveys/{$survey->id}/applications/{$draft->id}/edit", $dark, $mobile)
        ->assertSee('Editar borrador')
        ->assertSee('A quién se invita')
        ->assertNoJavaScriptErrors();
})->with([
    'light desktop' => [false, false],
    'dark mobile' => [true, true],
]);

it('groups each choice under its legend, and its chosen chips take a finger on a phone', function (): void {
    $tenant = surveysPanel();
    $survey = applicationReadySurvey($tenant);
    App\Modules\Tenancy\Models\WorkCenter::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Planta Apodaca']);

    visitPage('surveys/new-application', "/admin/acme/surveys/{$survey->id}/applications/create", false, true)
        ->assertPresent('fieldset:has(> legend:has-text("Cómo llega")) input[value="roster"]')
        ->click('Por plantilla')
        ->assertPresent('fieldset:has(> legend:has-text("A quién se invita")) input[value="all"]')
        ->click('Por centro y área')
        ->click('#audience-center')
        ->type('[role="combobox"][aria-controls="audience-center-options"]', 'Apodaca')
        ->click('#audience-center-options [role="option"]:has-text("Planta Apodaca")')
        ->assertPresent('[aria-label="Quitar Planta Apodaca"]')
        ->assertScript(smallTouchTargets(), '')
        ->assertNoJavaScriptErrors();
});
