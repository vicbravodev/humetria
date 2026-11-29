<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;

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
