<?php

declare(strict_types=1);

use App\Modules\Assistant\Support\Readers\RecruitmentReader;
use App\Modules\Assistant\Tools\GetComplianceOverview;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\ApplicationFactory;
use Database\Factories\Recruitment\CandidateFactory;
use Database\Factories\Recruitment\DataRequestFactory;
use Database\Factories\Recruitment\InterviewFactory;
use Database\Factories\Recruitment\InterviewInterviewerFactory;
use Database\Factories\Recruitment\OfferFactory;
use Database\Factories\Recruitment\PipelineStageFactory;
use Database\Factories\Recruitment\RequisitionFactory;
use Database\Factories\Recruitment\StageTransitionFactory;
use Database\Factories\Recruitment\VacancyFactory;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

mutates(RecruitmentReader::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-26 18:00:00');
    $this->a = Tenant::factory()->create();
    $this->scope = assistantScopeIn($this->a);
});

/** The line of Reclutamiento in the overview, or null when Humi does not tell it. */
function recruitmentLine(object $test): ?array
{
    return array_values(array_filter(toolCard(GetComplianceOverview::class, $test->scope)['rows'], fn (array $row): bool => $row['key'] === 'recruitment'))[0] ?? null;
}

it('says a company without open vacancies has none', function (): void {
    VacancyFactory::new()->createOne(['tenant_id' => $this->a->id, 'title' => 'Borrador de soldador']);

    expect(recruitmentLine($this))->toMatchArray(['label' => 'Reclutamiento', 'state' => 'not_applicable', 'stateLabel' => 'Sin vacantes abiertas', 'summary' => 'No tienes vacantes abiertas.']);
});

it('tells the counts of the process and never who applies nor to what', function (): void {
    $vacancy = VacancyFactory::new()->open()->createOne(['tenant_id' => $this->a->id, 'title' => 'Supervisora de turno nocturno']);
    $interview = PipelineStageFactory::new()->createOne(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'type' => StageType::Interview]);
    $candidate = CandidateFactory::new()->createOne(['tenant_id' => $this->a->id, 'name' => 'Rosalinda Quintanar']);
    ApplicationFactory::new()->createOne(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'pipeline_stage_id' => $interview->id, 'candidate_id' => $candidate->id]);
    ApplicationFactory::new()->count(2)->create(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'pipeline_stage_id' => $interview->id]);

    expect(recruitmentLine($this))->toMatchArray(['state' => 'in_progress', 'stateLabel' => 'En curso', 'summary' => 'Tienes 1 vacante abierta con 3 postulaciones activas: 3 en entrevista.']);

    RequisitionFactory::new()->count(2)->create(['tenant_id' => $this->a->id]);
    OfferFactory::new()->sent()->create(['tenant_id' => $this->a->id]);
    DataRequestFactory::new()->create(['tenant_id' => $this->a->id, 'due_on' => '2026-11-28']);

    $line = recruitmentLine($this);

    expect($line)->toMatchArray(['state' => 'pending', 'stateLabel' => 'Pendiente'])
        ->and($line['summary'])->toBe('Tienes 1 vacante abierta con 3 postulaciones activas: 3 en entrevista. 2 requisiciones por aprobar. 1 oferta por responder. 1 solicitud de derechos ARCO vence en 5 días o menos.')
        ->and(json_encode($line))->not->toContain('Rosalinda')->not->toContain('Supervisora');
});

it('tells the interviews to come and the scorecards still owed, never who interviews', function (): void {
    $vacancy = VacancyFactory::new()->open()->createOne(['tenant_id' => $this->a->id]);
    $application = ApplicationFactory::new()->createOne(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id]);
    $held = InterviewFactory::new()->createOne(['tenant_id' => $this->a->id, 'application_id' => $application->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHour()]);
    InterviewFactory::new()->createOne(['tenant_id' => $this->a->id, 'application_id' => $application->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);
    InterviewInterviewerFactory::new()->count(2)->create(['tenant_id' => $this->a->id, 'interview_id' => $held->id]);

    expect(recruitmentLine($this)['summary'])->toBe('Tienes 1 vacante abierta con 1 postulación activa: 1 en postulación. 1 entrevista por venir. 2 evaluaciones de entrevista por enviar.');
});

it('links to the vacancies, which whoever hears the line may open', function (): void {
    expect(recruitmentLine($this)['link'])->toBe("/admin/{$this->a->slug}/recruitment/vacancies");
});

it('tells the pending work even without open vacancies', function (): void {
    RequisitionFactory::new()->create(['tenant_id' => $this->a->id]);

    expect(recruitmentLine($this))->toMatchArray(['state' => 'pending', 'stateLabel' => 'Pendiente', 'summary' => 'No tienes vacantes abiertas. 1 requisición por aprobar.']);
});

it('tells nothing to whoever may not see recruitment', function (): void {
    Role::query()->whereNull('tenant_id')->where('name', 'hr')->sole()->revokePermissionTo('view-recruitment');
    resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->scope = assistantScopeIn($this->a);

    expect(recruitmentLine($this))->toBeNull();
});

it('tells nothing to a company without the module, and tells it to one whose plan has it', function (): void {
    VacancyFactory::new()->open()->createOne(['tenant_id' => $this->a->id]);
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config()->string('app.display_timezone')));

    expect(recruitmentLine($this))->toBeNull();

    resolve(CompanyModules::class)->syncPlan($this->a->id, ['recruitment'], CarbonImmutable::now(config()->string('app.display_timezone')));

    expect(recruitmentLine($this))->toMatchArray(['state' => 'in_progress', 'summary' => 'Tienes 1 vacante abierta, aún sin postulaciones activas.']);
});

it('tells the median time to fill of the last 12 months, a count and never whom', function (): void {
    VacancyFactory::new()->open()->createOne(['tenant_id' => $this->a->id]);
    $vacancy = VacancyFactory::new()->open()->createOne(['tenant_id' => $this->a->id, 'published_at' => '2026-09-01 18:00:00']);
    StageTransitionFactory::new()->createOne(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'event' => TransitionEvent::Accepted, 'from_type' => StageType::Offer, 'to_type' => StageType::Offer, 'occurred_at' => '2026-10-01 18:00:00']);

    expect(recruitmentLine($this)['summary'] ?? '')->toEndWith('Tiempo para cubrir una plaza: 30 días (mediana de los últimos 12 meses).');
});

it('tells how many candidates the retention erases this month, never whom', function (): void {
    Database\Factories\Recruitment\RecruitmentSettingFactory::new()->createOne(['tenant_id' => $this->a->id, 'block_days' => 30]);
    CandidateFactory::new()->createOne(['tenant_id' => $this->a->id, 'name' => 'Mónica Saldaña', 'blocked_at' => now()->subDays(27)]);
    CandidateFactory::new()->createOne(['tenant_id' => $this->a->id, 'blocked_at' => now()->subDays(28)]);
    // Erased on December 1: next month.
    CandidateFactory::new()->createOne(['tenant_id' => $this->a->id, 'blocked_at' => now()->subDays(25)]);

    $line = recruitmentLine($this);
    expect($line['summary'] ?? '')->toContain('2 candidatos se borran este mes al terminar su plazo de retención.')
        ->not->toContain('Mónica')
        ->and($line['state'] ?? null)->toBe('not_applicable');

    App\Modules\Recruitment\Models\Candidate::query()->withoutGlobalScopes()->where('name', 'Mónica Saldaña')->delete();
    expect(recruitmentLine($this)['summary'] ?? '')->toContain('1 candidato se borra este mes al terminar su plazo de retención.');
});
