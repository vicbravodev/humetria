<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\HiringManager;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Models\Tenant;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/**
 * Jesús, a boss of Aceros del Norte marked as hiring manager: his vacancy with Daniel in interview (his CV, a reading of
 * the AI and a kit of one question), an interview with him next Thursday and a requisition of his waiting for RH.
 *
 * @return array{boss: string, vacancy: string, application: string}
 */
function hiringPortalForBrowser(): array
{
    test()->travelTo('2026-11-27 18:00:00');
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    workIn($tenant);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $boss = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Jesús Treviño Garza']);
    HiringManager::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $boss->id]);
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => 'Técnico de mantenimiento eléctrico', 'hiring_manager_employee_id' => $boss->id]);
    $stage = PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => 'Entrevista', 'type' => StageType::Interview, 'position' => 0]);
    $daniel = Candidate::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Daniel Rocha Garza']);
    $application = Application::factory()->create(['tenant_id' => $tenant->id, 'candidate_id' => $daniel->id, 'vacancy_id' => $vacancy->id, 'pipeline_stage_id' => $stage->id]);
    CandidateFile::factory()->create(['tenant_id' => $tenant->id, 'candidate_id' => $daniel->id, 'original_name' => 'CV-Daniel-Rocha.pdf']);
    $criterion = JobCriterion::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'text' => 'Lectura de diagramas eléctricos', 'position' => 0]);
    AiAssessment::factory()->create(['tenant_id' => $tenant->id, 'application_id' => $application->id, 'met_count' => 1, 'criteria_count' => 1, 'verdicts' => [['criterion_id' => $criterion->id, 'verdict' => 'meets']]]);
    $kit = InterviewKit::factory()->create(['tenant_id' => $tenant->id, 'pipeline_stage_id' => $stage->id]);
    KitQuestion::factory()->create(['tenant_id' => $tenant->id, 'interview_kit_id' => $kit->id, 'job_criterion_id' => $criterion->id, 'text' => '¿Cómo localizaría una falla en el contactor?']);
    $interview = Interview::factory()->create(['tenant_id' => $tenant->id, 'application_id' => $application->id, 'starts_at' => '2026-12-03 16:00:00', 'ends_at' => '2026-12-03 17:00:00', 'location' => 'Sala 2, CEDIS Escobedo']);
    InterviewInterviewer::factory()->create(['tenant_id' => $tenant->id, 'interview_id' => $interview->id, 'interviewer_key' => "employee:{$boss->id}"]);
    Requisition::factory()->create(['tenant_id' => $tenant->id, 'requested_by_employee_id' => $boss->id, 'job_title' => 'Electricista de turno nocturno']);

    return ['boss' => $boss->id, 'vacancy' => $vacancy->id, 'application' => $application->id];
}

/**
 * The boss enters, proves it is them at their «Contratación» and then opens `$path`, a page behind the recent proof, which
 * shows `$text`. Use as the `$reach` of visitPage() with «Contratación» as its address.
 *
 * @return Closure(Pest\Browser\Api\AwaitableWebpage|Pest\Browser\Api\PendingAwaitablePage|Pest\Browser\Api\On): Pest\Browser\Api\AwaitableWebpage
 */
function hiringProvedAt(string $boss, string $path, string $text): Closure
{
    $enter = enteringProvedTo($boss, 'Las plazas que pidió y las vacantes de su equipo.');

    return fn (Pest\Browser\Api\AwaitableWebpage|Pest\Browser\Api\PendingAwaitablePage|Pest\Browser\Api\On $pending): Pest\Browser\Api\AwaitableWebpage => openPath($enter($pending), $path)->waitForText($text);
}

// Board «Portal · Contratación»: the boss's own frame, one column.
it('shows the boss their next interview, their vacancies and the openings they asked for', function (bool $dark, bool $mobile): void {
    $team = hiringPortalForBrowser();

    visitPage('recruitment/portal/hiring', '/me/acme/hiring', $dark, $mobile, enteringTo($team['boss'], 'Las plazas que pidió y las vacantes de su equipo.'))
        ->assertNotPresent('[data-sidebar="sidebar"]')
        ->assertSee('Su próxima entrevista')
        ->assertSee('jue 3 dic, 10:00 · Sala 2, CEDIS Escobedo')
        ->assertDontSee('Daniel Rocha Garza')
        ->assertSee('1 candidato')
        ->assertSee('Electricista de turno nocturno · 1 plaza')
        ->assertSee('Esperando a RH')
        ->assertSee('Pedir una plaza')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('asks for an opening from the sheet', function (): void {
    $team = hiringPortalForBrowser();

    visitPage('recruitment/portal/hiring', '/me/acme/hiring', reach: enteringProvedTo($team['boss'], 'Las plazas que pidió y las vacantes de su equipo.'))
        ->press('Pedir una plaza')
        ->type('#requisition-job', 'Ayudante de electricista')
        ->type('#requisition-why', 'Las fallas del turno nocturno esperan a la mañana.')
        ->press('Enviar a Recursos Humanos')
        ->waitForText('Enviamos su solicitud a Recursos Humanos')
        ->assertSee('Ayudante de electricista · 1 plaza')
        ->assertNoJavaScriptErrors();
});

it('lists the candidates of a vacancy behind a recent proof', function (bool $dark, bool $mobile): void {
    $team = hiringPortalForBrowser();
    $url = "/me/acme/hiring/vacancies/{$team['vacancy']}";

    visitPage('recruitment/portal/vacancy', '/me/acme/hiring', $dark, $mobile, hiringProvedAt($team['boss'], $url, 'Daniel Rocha Garza'))
        ->assertSee('Daniel Rocha Garza')
        ->assertSee('Su evaluación')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

// Board «Portal · Candidato y scorecard».
it('shows a candidate with their CV, the AI reading and the kit, and no button to move them', function (bool $dark, bool $mobile): void {
    $team = hiringPortalForBrowser();
    $url = "/me/acme/hiring/applications/{$team['application']}";

    visitPage('recruitment/portal/candidate', '/me/acme/hiring', $dark, $mobile, hiringProvedAt($team['boss'], $url, 'Ver su CV'))
        ->assertSee('Ver esta ficha queda registrado.')
        ->assertSee('Ver su CV')
        ->assertSee('Cumple 1 de 1')
        ->assertSee('¿Cómo localizaría una falla en el contactor?')
        ->assertSee('Enviar mi evaluación')
        ->assertDontSee('Mover')
        ->assertDontSee('Rechazar')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('sends the scorecard from the foot of the page', function (): void {
    $team = hiringPortalForBrowser();
    $url = "/me/acme/hiring/applications/{$team['application']}";

    visitPage('recruitment/portal/candidate', '/me/acme/hiring', reach: hiringProvedAt($team['boss'], $url, 'Ver su CV'))
        ->click('label:has-text("3 · Ejemplo claro")')
        ->click('label:has(input[name="recommendation"][value="yes"])')
        ->press('Enviar mi evaluación')
        ->waitForText('Recibimos su evaluación')
        ->assertDontSee('Enviar mi evaluación')
        ->assertNoJavaScriptErrors();

    expect(Scorecard::query()->withoutGlobalScopes()->where('interviewer_key', "employee:{$team['boss']}")->count())->toBe(1);
});

// Board «Ajustes», tab «Jefes que contratan».
it('lists the hiring managers in the settings', function (bool $dark, bool $mobile): void {
    signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    HiringManager::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Martha Ríos Cantú'])->id]);

    visitPage('recruitment/settings', '/admin/acme/recruitment/settings?tab=hiring', $dark, $mobile)
        ->assertSee('Jefes que contratan')
        ->assertSee('Martha Ríos Cantú')
        ->assertSee('Marcar a un jefe')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('says what comes next for a candidate who has nothing to read yet', function (): void {
    $team = hiringPortalForBrowser();
    CandidateFile::query()->delete();
    AiAssessment::query()->delete();
    InterviewInterviewer::query()->delete();
    Interview::query()->delete();
    $url = "/me/acme/hiring/applications/{$team['application']}";

    visitPage('recruitment/portal/candidate', '/me/acme/hiring', reach: hiringProvedAt($team['boss'], $url, 'Daniel Rocha Garza'))
        ->assertSee('Aún no tiene CV ni respuestas')
        ->assertSee('Recursos Humanos le avisará cuando le toque evaluar a esta persona.')
        ->assertNoJavaScriptErrors();
});
