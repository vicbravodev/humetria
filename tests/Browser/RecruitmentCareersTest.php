<?php

declare(strict_types=1);

use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\EmploymentType;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Enums\WorkMode;
use App\Modules\Recruitment\Models\CareersLocation;
use App\Modules\Recruitment\Models\CareersPage;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyQuestion;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

/** A company with its careers page written and one open vacancy, as a candidate finds it. */
function careersCompany(bool $content = true): Tenant
{
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $center = WorkCenter::factory()->for($tenant)->create(['name' => 'CEDIS Escobedo', 'municipality' => 'General Escobedo']);
    $vacancy = Vacancy::factory()->open()->create([
        'tenant_id' => $tenant->id,
        'title' => 'Técnico de mantenimiento eléctrico',
        'slug' => 'tecnico',
        'area' => 'Mantenimiento',
        'work_center_id' => $center->id,
        'work_mode' => WorkMode::Onsite,
        'employment_type' => EmploymentType::FullTime,
        'salary_min_cents' => 1_800_000,
        'salary_max_cents' => 2_200_000,
        'salary_unit' => 'MONTH',
        'description' => 'Mantenga en marcha los montacargas y los tableros del CEDIS.',
        'schedule' => 'Turnos rotativos de 8 horas',
        'contract_type' => 'indefinite',
        'probation_days' => 30,
        'daily_tasks' => $content ? ['Revisar y reparar tableros eléctricos.', 'Atender paros de línea.'] : [],
        'benefits' => $content ? ['Vales de despensa', 'Comedor subsidiado'] : [],
        'reports_to' => $content ? 'Jefe de mantenimiento' : null,
        'team_size' => $content ? 12 : null,
        'extra_steps' => $content ? [['title' => 'Prueba práctica', 'time' => 'Unos 30 minutos']] : [],
        'ai_enabled' => true,
    ]);
    Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => 'Operador de montacargas', 'slug' => 'operador', 'area' => 'Almacén', 'work_mode' => WorkMode::Onsite]);
    Vacancy::factory()->create(['tenant_id' => $tenant->id, 'title' => 'Analista de nómina', 'slug' => 'cerrada', 'status' => VacancyStatus::Closed, 'published_at' => now()]);

    if ($content) {
        JobCriterion::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'text' => 'Constancia DC-3 vigente', 'kind' => CriterionKind::Required, 'position' => 1]);
        JobCriterion::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'text' => 'Manejo de PLC', 'kind' => CriterionKind::Preferred, 'position' => 2]);
        VacancyQuestion::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'text' => '¿Puede rolar turnos, incluido el nocturno?', 'position' => 1]);
        CareersLocation::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'public_address' => 'Av. Las Torres 1200, Gral. Escobedo, N.L.', 'how_to_get_there' => 'Transporte de personal desde la estación Sendero.']);
        RecruitmentSetting::factory()->create(['tenant_id' => $tenant->id, 'ai_enabled' => true, 'privacy_notice' => 'Aviso de privacidad para candidatos de Aceros del Norte.']);
        CareersPage::factory()->create([
            'tenant_id' => $tenant->id,
            'headline' => 'Acero para Nuevo León, y un lugar donde su oficio crece.',
            'pitch' => 'Somos 420 personas en tres centros de trabajo.',
            'facts' => [['value' => '420', 'label' => 'personas trabajan aquí'], ['value' => 'Desde 1987', 'label' => 'en Monterrey']],
            'values' => [['icon' => 'shield', 'title' => 'La seguridad va primero', 'text' => 'Cada turno empieza con su plática de seguridad.']],
            'benefits' => ['Aguinaldo de 30 días', 'Fondo de ahorro'],
            'testimonials' => [['id' => 'a', 'text' => 'Entré como ayudante general hace nueve años.', 'name' => 'Martha Elena Rodríguez', 'role' => 'Coordinadora de mantenimiento', 'tenure' => '9 años en la empresa', 'consent_at' => '2026-11-01']],
        ]);
    }

    return $tenant;
}

it('shows the job board with the company content, its vacancies and its process', function (bool $dark, bool $mobile): void {
    careersCompany();

    visitPage('recruitment/public/careers', '/empleos/acme', $dark, $mobile)
        ->assertSee('Acero para Nuevo León, y un lugar donde su oficio crece.')
        ->assertSee('Ver las 2 vacantes')
        ->assertSee('420')
        ->assertSee('Vacantes abiertas')
        ->assertSee('Técnico de mantenimiento eléctrico')
        ->assertSee("\$18,000.00\u{A0}MXN a \$22,000.00\u{A0}MXN al mes")
        ->assertSee('Operador de montacargas')
        ->assertDontSee('Analista de nómina')
        ->assertSee('Por qué trabajar en Aceros del Norte')
        ->assertSee('Prestaciones para todo el personal')
        ->assertSee('Martha Elena Rodríguez')
        ->assertSee('Qué pasa después de postularse')
        ->assertSee('Igualdad de oportunidades')
        ->assertSee('Aviso de privacidad para candidatos');
})->with($looks);

it('leaves out every section the company left empty, with no placeholder', function (): void {
    careersCompany(content: false);

    visitPage('recruitment/public/careers', '/empleos/acme')
        ->assertSee('Trabaje en Aceros del Norte')
        ->assertSee('Vacantes abiertas')
        ->assertSee('Qué pasa después de postularse')
        ->assertDontSee('Por qué trabajar en')
        ->assertDontSee('Prestaciones para todo el personal')
        ->assertDontSee('Conozca al equipo')
        ->assertDontSee('La sube la empresa')
        ->assertDontSee('Aviso de privacidad para candidatos');
});

it('searches the vacancies on the server as the person types', function (): void {
    careersCompany();

    visitPage('recruitment/public/careers', '/empleos/acme')
        ->type('[aria-label="Buscar por puesto"]', 'montacargas')
        ->waitForText('1 vacante')
        ->assertSee('Operador de montacargas')
        ->assertDontSee('Técnico de mantenimiento eléctrico');
});

it('shows a vacancy with its facts, what it asks and offers, its process and the form to apply', function (bool $dark, bool $mobile): void {
    careersCompany();

    $page = visitPage('recruitment/public/vacancy', '/empleos/acme/tecnico', $dark, $mobile)
        ->assertSee('Todas las vacantes de Aceros del Norte')
        ->assertSee('Técnico de mantenimiento eléctrico')
        ->assertSee('al mes, antes de impuestos')
        ->assertSee('CEDIS Escobedo, General Escobedo')
        ->assertSee('Por tiempo indeterminado, con 30 días de prueba')
        ->assertSee('Lo que hará día a día')
        ->assertSee('Constancia DC-3 vigente')
        ->assertSee('Si no lo tiene, postúlese igual: le enseñamos.')
        ->assertSee('Prestaciones de este puesto')
        ->assertSee('Dónde trabajará')
        ->assertSee('12 personas')
        ->assertSee('Prueba práctica')
        ->assertSee('Igualdad de oportunidades')
        ->assertSee('Postularme a esta vacante')
        ->assertSee('¿Puede rolar turnos, incluido el nocturno?')
        ->assertSee('No quiero que revisen mi CV con inteligencia artificial.')
        ->assertSee('Enviar mi postulación');

    $mobile
        ? $page->assertSee("Postularme · \$18,000.00\u{A0}MXN a \$22,000.00\u{A0}MXN")
        : $page->assertSee('Compartir por WhatsApp')->assertSee('Copiar enlace');
})->with($looks);

it('says a closed vacancy no longer takes applications, with the way to the others', function (bool $dark, bool $mobile): void {
    careersCompany();

    visitPage('recruitment/public/closed', '/empleos/acme/cerrada', $dark, $mobile)
        ->assertSee('Esta vacante ya se cerró')
        ->assertSee('Analista de nómina ya no recibe postulaciones.')
        ->assertSee('Ver otras vacantes');
})->with($looks);

it('keeps the summary of a vacancy in sight beside the page on a desk, without the facts the page already says', function (): void {
    careersCompany();
    $page = resizeTo(visitPage('recruitment/public/vacancy', '/empleos/acme/tecnico'), 1350);

    $page->assertDontSeeIn('[aria-label="Resumen de la vacante"]', "\$18,000.00\u{A0}MXN a \$22,000.00\u{A0}MXN")
        ->assertSeeIn('[aria-label="Resumen de la vacante"]', 'Postularme')
        ->assertScript('() => { window.scrollTo(0, 1500); return new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(() => { const top = document.querySelector(\'[aria-label="Resumen de la vacante"]\').getBoundingClientRect().top; resolve(top >= 0 && top < 200); }))); }', true);
});

it('shows the privacy notice of the form as a link', function (): void {
    careersCompany();

    visitPage('recruitment/public/vacancy', '/empleos/acme/tecnico')
        ->assertScript('() => { const link = [...document.querySelectorAll(\'a[href="#aviso"]\')].find((a) => a.textContent.includes("aviso de privacidad")); return getComputedStyle(link).textDecorationLine.includes("underline"); }', true);
});

it('says under the title how many vacancies are open and where, when the company wrote no facts', function (): void {
    careersCompany(content: false);

    visitPage('recruitment/public/careers', '/empleos/acme')
        ->assertSeeIn('section[aria-labelledby="hero-title"]', 'abierta')
        ->assertSeeIn('section[aria-labelledby="hero-title"]', 'de trabajo')
        ->assertNoJavaScriptErrors();
});
