<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\ApplyInternally;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/** An open vacancy of `$tenant` with its first stage. */
function internalVacancyForBrowser(Tenant $tenant, array $attributes): Vacancy
{
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, ...$attributes]);
    PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => 'Postulados', 'type' => StageType::Applied, 'position' => 0]);

    return $vacancy;
}

/** Pedro, of Aceros del Norte: two vacancies open for the company's people, and he already applied to one. */
function internalVacanciesForBrowser(?string $email = 'pedro@acme.mx'): string
{
    test()->travelTo('2026-11-27 18:00:00');
    $tenant = Tenant::query()->where('slug', 'acme')->first() ?? Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    workIn($tenant);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    App\Modules\Recruitment\Models\RecruitmentSetting::query()->firstOrFail()->update(['ai_enabled' => true]);
    $center = WorkCenter::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Planta Apodaca']);
    $pedro = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Pedro Salinas Ortiz', 'email' => $email]);
    internalVacancyForBrowser($tenant, [
        'title' => 'Supervisor de turno nocturno', 'audience' => 'internal', 'work_center_id' => $center->id, 'work_mode' => 'onsite',
        'salary_min_cents' => 2400000, 'salary_max_cents' => 2800000, 'salary_unit' => 'MONTH', 'description' => 'Coordina al equipo del turno de noche.', 'published_at' => now(), 'ai_enabled' => true,
    ]);
    $applied = internalVacancyForBrowser($tenant, ['title' => 'Técnico de mantenimiento eléctrico', 'audience' => 'both', 'published_at' => now()->subDay()]);
    resolve(ApplyInternally::class)->handle($applied, $pedro->id);

    return $pedro->id;
}

// Board «Portal · Vacantes internas».
it('shows the person the vacancies for the company\'s people', function (bool $dark, bool $mobile): void {
    $pedro = internalVacanciesForBrowser();

    visitPage('recruitment/portal/internal-vacancies', '/me/acme/jobs', $dark, $mobile, enteringTo($pedro, 'Puestos abiertos para la gente de Aceros del Norte'))
        ->assertNotPresent('[data-sidebar="sidebar"]')
        ->assertSee('Supervisor de turno nocturno')
        ->assertSee('Solo interna')
        ->assertSee('Planta Apodaca · Presencial')
        ->assertSee("\$24,000.00\u{A0}MXN a \$28,000.00\u{A0}MXN al mes")
        // Before any click: the notice of the AI is recorded with the application.
        ->assertSee('Puede oponerse desde el enlace que le enviaremos por correo.')
        // How their applications stand shows only after a recent proof.
        ->assertDontSee('Se postuló el')
        ->assertSee('Ver mis postulaciones')
        ->assertSee('Su postulación la ve Recursos Humanos y quien entrevista para ese puesto.')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('shows the person their own applications after proving it is them', function (bool $dark, bool $mobile): void {
    $pedro = internalVacanciesForBrowser();
    $enter = enteringProvedTo($pedro, 'Puestos abiertos para la gente de Aceros del Norte');

    visitPage('recruitment/portal/internal-vacancies', '/me/acme/jobs', $dark, $mobile, fn ($pending) => openPath($enter($pending), '/me/acme/jobs/mine')->waitForText('Se postuló el'))
        ->assertSee('Se postuló el 27 de noviembre de 2026. Recursos Humanos le avisará cuando avance.')
        ->assertDontSee('Ver mis postulaciones')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('reads the vacancy and applies with one click, after proving it is them', function (): void {
    $pedro = internalVacanciesForBrowser();

    visitPage('recruitment/portal/internal-vacancies', '/me/acme/jobs', reach: enteringProvedTo($pedro, 'Puestos abiertos para la gente de Aceros del Norte'))
        ->press('Ver el puesto')
        ->waitForText('Coordina al equipo del turno de noche.')
        ->press('Postularme')
        ->waitForText('Se postuló el 27 de noviembre de 2026', 'article')
        ->assertDontSee('Postularme')
        ->assertNoJavaScriptErrors();
});

it('says on the card why an application could not be taken', function (): void {
    internalVacanciesForBrowser();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    // Luis's email is already with the candidate of someone else.
    $luis = Employee::factory()->create(['tenant_id' => $tenant->id, 'email' => 'luis@acme.mx']);
    App\Modules\Recruitment\Models\Candidate::factory()->create(['tenant_id' => $tenant->id, 'email' => 'luis@acme.mx', 'employee_id' => Employee::factory()->create(['tenant_id' => $tenant->id])->id]);

    visitPage('recruitment/portal/internal-vacancies', '/me/acme/jobs', reach: enteringProvedTo($luis->id, 'Puestos abiertos para la gente de Aceros del Norte'))
        ->click('article:first-of-type button[type="submit"]')
        ->waitForText('No pudimos registrar su postulación. Pida ayuda a Recursos Humanos.')
        ->assertNoJavaScriptErrors();
});

it('says so when there is no vacancy for the company\'s people', function (): void {
    test()->travelTo('2026-11-27 18:00:00');
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    workIn($tenant);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $pedro = Employee::factory()->create(['tenant_id' => $tenant->id]);

    visitPage('recruitment/portal/internal-vacancies', '/me/acme/jobs', reach: enteringTo($pedro->id, 'Puestos abiertos para la gente de Aceros del Norte'))
        ->assertSee('Hoy no hay vacantes internas')
        ->assertNoJavaScriptErrors();
});

it('RH opens the page of an internal candidate without an email', function (): void {
    signInToPanel();
    $pedro = internalVacanciesForBrowser(null);
    $candidate = App\Modules\Recruitment\Models\Candidate::query()->where('employee_id', $pedro)->sole();

    visitPage('recruitment/candidate', "/admin/acme/recruitment/candidates/{$candidate->id}")
        ->assertSee('Pedro Salinas Ortiz')
        ->assertSee('Empleado interno')
        // No empty line for an email they do not have.
        ->assertNotPresent('main svg.lucide-mail')
        ->assertNoJavaScriptErrors();
});
