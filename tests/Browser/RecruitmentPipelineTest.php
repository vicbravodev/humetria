<?php

declare(strict_types=1);

use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Models\Tenant;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/** An open vacancy with its six stages, two candidates waiting (one failed a knockout question) and one in interview. */
function pipelineForBrowser(): Vacancy
{
    signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => 'Técnico de mantenimiento eléctrico']);
    $stages = [['Postulados', StageType::Applied], ['Filtro', StageType::Screening], ['Entrevista', StageType::Interview], ['Evaluación', StageType::Assessment], ['Oferta', StageType::Offer], ['Contratados', StageType::Hired]];

    foreach ($stages as $position => [$name, $type]) {
        PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => $name, 'type' => $type, 'position' => $position]);
    }

    $stage = fn (StageType $type): string => PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', $type)->valueOrFail('id');
    $apply = function (string $name, StageType $type, array $overrides = []) use ($tenant, $vacancy, $stage): Application {
        $candidate = Candidate::factory()->create(['tenant_id' => $tenant->id, 'name' => $name]);

        return Application::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'candidate_id' => $candidate->id, 'pipeline_stage_id' => $stage($type), ...$overrides]);
    };
    $first = $apply('Rogelio Cantú Villarreal', StageType::Applied, ['applied_at' => now()->subDays(6)]);
    AiAssessment::factory()->create(['tenant_id' => $tenant->id, 'application_id' => $first->id, 'met_count' => 4, 'criteria_count' => 5]);
    $apply('Itzel Garza Ochoa', StageType::Applied, ['knockout_failed_at' => now()]);
    $apply('Daniel Rocha Garza', StageType::Interview);

    return $vacancy;
}

it('shows the process of a vacancy by stage', function (bool $dark, bool $mobile): void {
    $vacancy = pipelineForBrowser();

    $page = visitPage('recruitment/vacancy', "/admin/acme/recruitment/vacancies/{$vacancy->id}", $dark, $mobile)
        ->assertSee('Técnico de mantenimiento eléctrico')
        ->assertSee('En proceso')
        ->assertSee('1 postulación no cumple un requisito indispensable.')
        ->assertSee('Ver solo las 1')
        ->assertSee('Rogelio Cantú Villarreal')
        ->assertSee('Cumple 4 de 5')
        ->assertSee('Hace 6 días')
        ->assertSee('No cumple un indispensable')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    // On a phone the lanes become tabs: only the stage in focus shows.
    $mobile
        ? $page->assertVisible('nav[aria-label="Etapas del proceso"]')->assertDontSee('Daniel Rocha Garza')
        : $page->assertSee('Daniel Rocha Garza');
})->with($looks);

it('rejects the chosen applications in bulk with a reason', function (): void {
    $vacancy = pipelineForBrowser();

    visitPage('recruitment/vacancy', "/admin/acme/recruitment/vacancies/{$vacancy->id}")
        ->click('[aria-label="Elegir a Itzel Garza Ochoa"]')
        ->assertSee('1 postulación elegida')
        ->click('Rechazar con motivo')
        ->assertSee('Rechazar 1 postulación')
        ->click('#reject-reason')
        ->click('#reject-reason-options-0')
        ->click('Rechazar')
        ->assertSee('1 postulación rechazada.')
        ->assertNoJavaScriptErrors();

    workIn(Tenant::query()->where('slug', 'acme')->firstOrFail());
    $itzel = Candidate::query()->where('name', 'Itzel Garza Ochoa')->sole();
    expect(Application::query()->where('candidate_id', $itzel->id)->sole()->disposition)->toBe(Disposition::Rejected);
});

it('opens the process at a stage from the number of the vacancies list', function (): void {
    pipelineForBrowser();

    visitPage('recruitment/vacancies', '/admin/acme/recruitment/vacancies')
        ->click('[aria-label="1 en Entrevista"]')
        ->assertSee('Daniel Rocha Garza')
        ->assertScript('() => new URL(window.location.href).searchParams.get("stage")', 'interview')
        ->assertScript(currentInertiaComponent('recruitment/vacancy'), 'recruitment/vacancy')
        ->assertNoJavaScriptErrors();
});

it('shows a viewer how many are in each stage, never who', function (): void {
    $vacancy = pipelineForBrowser();
    test()->actingAs(memberOf(Tenant::query()->where('slug', 'acme')->firstOrFail(), App\Modules\Tenancy\Enums\TenantRole::Viewer));

    visitPage('recruitment/vacancy', "/admin/acme/recruitment/vacancies/{$vacancy->id}")
        ->assertSee('Solo quien revisa candidatos ve quiénes son.')
        ->assertDontSee('Rogelio Cantú Villarreal')
        ->assertDontSee('Buscar candidato')
        ->assertNoJavaScriptErrors();
});

it('runs the board to the edges of the page and fades the side that has more lanes', function (): void {
    $vacancy = pipelineForBrowser();
    $page = resizeTo(visitPage('recruitment/vacancy', "/admin/acme/recruitment/vacancies/{$vacancy->id}"), 1350);
    $board = 'document.querySelector(\'[aria-label="Proceso por etapa"]\')';

    $page->assertScript("() => Math.round({$board}.getBoundingClientRect().left) === Math.round(document.querySelector('[data-slot=\"page-body\"]').getBoundingClientRect().left)", true)
        ->assertScript("() => [{$board}.hasAttribute('data-more-start'), {$board}.hasAttribute('data-more-end')]", [false, true])
        ->assertScript("() => new Promise((resolve) => { const board = {$board}; board.scrollLeft = board.scrollWidth; requestAnimationFrame(() => requestAnimationFrame(() => resolve([board.hasAttribute('data-more-start'), board.hasAttribute('data-more-end')]))); })", [true, false]);
});

it('sums up a closed vacancy above its board, with the way to how each application ended', function (bool $dark): void {
    $vacancy = pipelineForBrowser();
    Application::query()->where('vacancy_id', $vacancy->id)->update(['disposition' => 'closed', 'disposed_at' => now()]);
    $vacancy->update(['status' => App\Modules\Recruitment\Enums\VacancyStatus::Closed, 'closed_at' => '2026-11-20 18:00:00', 'close_reason' => 'Se canceló el turno nocturno.']);

    visitPage('recruitment/vacancy', "/admin/acme/recruitment/vacancies/{$vacancy->id}", $dark)
        ->assertSeeIn('[aria-label="Cierre de la vacante"]', 'Se cerró el 20 de noviembre de 2026: Se canceló el turno nocturno.')
        ->assertSeeIn('[aria-label="Cierre de la vacante"]', 'rechazadas o cerradas')
        // Nobody hired: the count is a fact, not a way to a view.
        ->assertScript('() => [...document.querySelectorAll(\'[aria-label="Cierre de la vacante"] a\')].some((a) => a.textContent.includes("contratada"))', false)
        ->assertSee('Rogelio Cantú Villarreal')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with(['light' => false, 'dark' => true]);
