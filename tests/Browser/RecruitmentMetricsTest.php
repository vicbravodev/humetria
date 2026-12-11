<?php

declare(strict_types=1);

use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\SystemSource;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Models\Tenant;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/** The company opened a vacancy 30 days ago and hired, 20 days after they applied, someone who came from its careers page. */
function hiredForMetricsInBrowser(): void
{
    signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'area' => 'Mantenimiento', 'published_at' => now()->subDays(30)]);
    $source = Source::system(SystemSource::CareersPage);
    $application = Application::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'source_id' => $source->id, 'disposition' => Disposition::Hired, 'disposed_at' => now(), 'applied_at' => now()->subDays(20)]);
    $steps = [[TransitionEvent::Applied, null, StageType::Applied, 20], [TransitionEvent::Offer, StageType::Applied, StageType::Offer, 5], [TransitionEvent::Accepted, StageType::Offer, StageType::Offer, 0], [TransitionEvent::Hired, StageType::Offer, StageType::Hired, 0]];

    foreach ($steps as [$event, $from, $to, $daysAgo]) {
        StageTransition::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'application_id' => $application->id, 'event' => $event, 'from_type' => $from, 'to_type' => $to, 'source_id' => $source->id, 'occurred_at' => now()->subDays($daysAgo)]);
    }
}

it('shows each metric with how it is calculated', function (bool $dark, bool $mobile): void {
    hiredForMetricsInBrowser();

    visitPage('recruitment/metrics', '/admin/acme/recruitment/metrics', $dark, $mobile)
        ->assertSeeIn('[data-slot="page-tabs"] [aria-current="page"]', 'Métricas')
        ->assertScript("() => document.querySelector('h1')?.textContent", 'Reclutamiento')
        ->assertSee('1 plaza cubierta en los últimos 12 meses')
        ->assertSee('30 días')
        ->assertSee('20 días')
        ->assertSee('De la requisición aprobada, o de la vacante abierta por RH, a la oferta aceptada (ISO/TS 30430).')
        ->assertSee('Conversión por etapa')
        ->assertSee('De las postulaciones del periodo, cuántas llegaron a cada etapa o la pasaron')
        ->assertSee('De las ofertas respondidas en el periodo, las aceptadas: 1 de 1.')
        ->assertSee('De dónde llegó quien se contrató')
        ->assertSee('Página de empleos')
        ->assertSee('Tiempo para cubrir, por mes')
        ->assertSee('no aplica el mínimo por grupo')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('says there is nothing in a period without movement, and the period stays chosen', function (): void {
    hiredForMetricsInBrowser();

    visitPage('recruitment/metrics', '/admin/acme/recruitment/metrics')
        ->click('Últimos 12 meses')
        ->click((string) (now()->year - 1))
        ->assertSee('Sin movimiento en el periodo')
        ->assertSee('Sin plazas cubiertas en '.(now()->year - 1))
        ->assertQueryStringHas('period', (string) (now()->year - 1))
        ->assertNoJavaScriptErrors();
});
