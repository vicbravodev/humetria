<?php

declare(strict_types=1);

use App\Modules\Assistant\Tools\GetRecruitmentStatus;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Recruitment\ApplicationFactory;
use Database\Factories\Recruitment\CandidateFactory;
use Database\Factories\Recruitment\DataRequestFactory;
use Database\Factories\Recruitment\OfferFactory;
use Database\Factories\Recruitment\PipelineStageFactory;
use Database\Factories\Recruitment\VacancyFactory;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

mutates(GetRecruitmentStatus::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-26 18:00:00');
    $this->a = Tenant::factory()->create();
});

/** @return array<string, string> the facts the tool tells `$scope` */
function recruitmentFactsOf(App\Modules\Assistant\Data\AssistantScope $scope): array
{
    return resolve(GetRecruitmentStatus::class, ['scope' => $scope])->facts();
}

/** An offer sent to someone who applied to an open vacancy with its range: it adds nothing but itself. */
function sentOffer(Tenant $tenant): void
{
    $open = VacancyFactory::new()->open()->createOne(['tenant_id' => $tenant->id, 'salary_min_cents' => 1_200_000, 'salary_max_cents' => 1_500_000, 'salary_unit' => 'MONTH']);
    OfferFactory::new()->sent()->createOne(['tenant_id' => $tenant->id, 'application_id' => ApplicationFactory::new()->createOne(['tenant_id' => $tenant->id, 'vacancy_id' => $open->id])->id]);
}

/**
 * Something of each fact in `$tenant`, `$count` times: a vacancy without its range, an application nobody has looked at in
 * a week, an offer sent, an ARCO request due in 3 days and an onboarding that owes a document.
 */
function recruitmentWork(Tenant $tenant, int $count = 1): void
{
    foreach (range(1, $count) as $ignored) {
        VacancyFactory::new()->createOne(['tenant_id' => $tenant->id, 'title' => 'Contadora de planta']);
        $open = VacancyFactory::new()->open()->createOne(['tenant_id' => $tenant->id, 'salary_min_cents' => 1_200_000, 'salary_max_cents' => 1_500_000, 'salary_unit' => 'MONTH']);
        ApplicationFactory::new()->createOne(['tenant_id' => $tenant->id, 'vacancy_id' => $open->id, 'applied_at' => now()->subWeek(), 'candidate_id' => CandidateFactory::new()->createOne(['tenant_id' => $tenant->id, 'name' => 'Rosalinda Quintanar'])->id]);
        sentOffer($tenant);
        DataRequestFactory::new()->createOne(['tenant_id' => $tenant->id, 'due_on' => '2026-11-29']);
        $file = OnboardingFileFactory::new()->createOne(['tenant_id' => $tenant->id, 'employee_id' => EmployeeFactory::new()->createOne(['tenant_id' => $tenant->id, 'name' => 'Evangelina Treviño'])->id]);
        OnboardingDocumentFactory::new()->createOne(['tenant_id' => $tenant->id, 'onboarding_file_id' => $file->id]);
    }
}

it('tells each fact with its count, and nothing of what is at zero', function (): void {
    $scope = assistantScopeIn($this->a);

    expect(recruitmentFactsOf($scope))->toBe([]);

    recruitmentWork($this->a);

    expect(recruitmentFactsOf($scope))->toBe([
        'recruitment.vacancies_without_range' => '1 vacante abierta sin rango salarial',
        'recruitment.applications_awaiting_review' => '1 postulación sin revisar desde hace más de 5 días',
        'recruitment.offers_unanswered' => '1 oferta sin respuesta',
        'recruitment.data_requests_due' => '1 solicitud de datos por vencer',
        'onboarding.pending_documents' => '1 ingreso con documentos pendientes',
        'invite.recruitment' => '1 solicitud de datos por vencer. ¿La revisamos?',
        'invite.onboarding' => '1 ingreso con documentos pendientes. ¿Lo revisamos?',
    ]);
});

it('says many as many', function (): void {
    recruitmentWork($this->a, 2);

    expect(recruitmentFactsOf(assistantScopeIn($this->a)))->toMatchArray([
        'recruitment.vacancies_without_range' => '2 vacantes abiertas sin rango salarial',
        'recruitment.applications_awaiting_review' => '2 postulaciones sin revisar desde hace más de 5 días',
        'recruitment.offers_unanswered' => '2 ofertas sin respuesta',
        'recruitment.data_requests_due' => '2 solicitudes de datos por vencer',
        'onboarding.pending_documents' => '2 ingresos con documentos pendientes',
        'invite.recruitment' => '2 solicitudes de datos por vencer. ¿Las revisamos?',
        'invite.onboarding' => '2 ingresos con documentos pendientes. ¿Los revisamos?',
    ]);
});

it('invites to the vacancies with the most urgent fact of recruitment it has: the legal clock of an ARCO request first', function (): void {
    $scope = assistantScopeIn($this->a);
    sentOffer($this->a);

    expect(recruitmentFactsOf($scope)['invite.recruitment'] ?? null)->toBe('1 oferta sin respuesta. ¿La revisamos?');

    $open = VacancyFactory::new()->open()->createOne(['tenant_id' => $this->a->id, 'salary_min_cents' => 1_200_000, 'salary_max_cents' => 1_500_000, 'salary_unit' => 'MONTH']);
    $applied = PipelineStageFactory::new()->createOne(['tenant_id' => $this->a->id, 'vacancy_id' => $open->id, 'pipeline_template_id' => null, 'type' => StageType::Applied]);
    ApplicationFactory::new()->createOne(['tenant_id' => $this->a->id, 'vacancy_id' => $open->id, 'pipeline_stage_id' => $applied->id, 'applied_at' => now()->subWeek()]);

    expect(recruitmentFactsOf($scope)['invite.recruitment'] ?? null)->toBe('1 postulación sin revisar desde hace más de 5 días. ¿La revisamos?');

    VacancyFactory::new()->createOne(['tenant_id' => $this->a->id]);

    expect(recruitmentFactsOf($scope)['invite.recruitment'] ?? null)->toBe('1 vacante abierta sin rango salarial. ¿La revisamos?');

    DataRequestFactory::new()->createOne(['tenant_id' => $this->a->id, 'due_on' => '2026-11-29']);

    expect(recruitmentFactsOf($scope)['invite.recruitment'] ?? null)->toBe('1 solicitud de datos por vencer. ¿La revisamos?');
});

it('lists each fact where it is acted on, and leads to the vacancy to analyze with AI', function (): void {
    recruitmentWork($this->a);
    $scope = assistantScopeIn($this->a, TenantRole::Owner);
    $vacancy = App\Modules\Recruitment\Models\Vacancy::query()->where('status', VacancyStatus::Draft)->sole();
    $card = toolCard(GetRecruitmentStatus::class, $scope);
    $base = "/admin/{$this->a->slug}";

    expect($card['rows'][0])->toBe(['title' => '1 vacante abierta sin rango salarial', 'link' => "{$base}/recruitment/vacancies/{$vacancy->id}/edit"])
        ->and($card)->toMatchArray(['render' => 'list', 'title' => 'Reclutamiento e ingresos', 'next' => ['label' => 'Analizar con IA', 'link' => "{$base}/recruitment/vacancies/{$vacancy->id}/edit"]])
        ->and(array_map(fn (array $row): array => [$row['title'], $row['link']], $card['rows']))->toBe([
            ['1 vacante abierta sin rango salarial', "{$base}/recruitment/vacancies/{$vacancy->id}/edit"],
            ['1 postulación sin revisar desde hace más de 5 días', "{$base}/recruitment/vacancies"],
            ['1 oferta sin respuesta', "{$base}/recruitment/offers"],
            ['1 solicitud de datos por vencer', "{$base}/recruitment/privacy"],
            ['1 ingreso con documentos pendientes', "{$base}/onboarding"],
        ]);
});

it('leads whoever may not edit vacancies nor answer ARCO requests to the vacancies they see', function (): void {
    recruitmentWork($this->a);
    $role = Role::query()->whereNull('tenant_id')->where('name', 'hr')->sole();
    $role->revokePermissionTo('manage-vacancies');
    $role->revokePermissionTo('manage-candidate-privacy');
    resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    $card = toolCard(GetRecruitmentStatus::class, assistantScopeIn($this->a));
    $vacancies = "/admin/{$this->a->slug}/recruitment/vacancies";

    expect($card['rows'][0]['link'])->toBe($vacancies)
        ->and($card['rows'][3]['link'])->toBe($vacancies)
        ->and($card['next'])->toBe(['label' => 'Ir al primer pendiente', 'link' => $vacancies]);
});

it('says when nothing waits', function (): void {
    expect(toolCard(GetRecruitmentStatus::class, assistantScopeIn($this->a)))->toMatchArray(['rows' => [], 'next' => null, 'note' => 'Nada espera en reclutamiento ni en ingresos por ahora.']);
});

it('no candidate or employee names in the facts or the tool output', function (): void {
    recruitmentWork($this->a, 2);
    $scope = assistantScopeIn($this->a, TenantRole::Owner);
    $told = json_encode([recruitmentFactsOf($scope), toolCard(GetRecruitmentStatus::class, $scope)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

    expect($told)->not->toContain('Rosalinda')->not->toContain('Quintanar')->not->toContain('Evangelina')->not->toContain('Treviño')->not->toContain('Contadora');
});

it('hidden when the module is off or the member lacks view-recruitment', function (): void {
    recruitmentWork($this->a);
    $modules = resolve(CompanyModules::class);
    $now = CarbonImmutable::now(config()->string('app.display_timezone'));

    // Without Reclutamiento: only what Ingresos tells.
    $modules->syncPlan($this->a->id, ['onboarding'], $now);
    // The company as it is now: the one loaded before the plan says it has every module.
    $this->a->refresh();
    expect(array_keys(recruitmentFactsOf(assistantScopeIn($this->a))))->toBe(['onboarding.pending_documents', 'invite.onboarding']);

    // Without either, Humi does not have the tool at all.
    $modules->syncPlan($this->a->id, ['nom035'], $now);
    $this->a->refresh();
    $this->actingAs(memberOf($this->a, TenantRole::Hr))->getJson(route('tenant.assistant.facts', $this->a->slug))->assertJsonMissingPath('facts.invite\.recruitment');
    expect(json_encode(resolve(App\Modules\Assistant\Support\LiveFacts::class)->for(assistantScopeIn($this->a)), JSON_THROW_ON_ERROR))->not->toContain('vacante')->not->toContain('ingreso');

    // With both, a member without view-recruitment hears only Ingresos, and one without view-onboarding only Reclutamiento.
    $modules->syncPlan($this->a->id, ['recruitment', 'onboarding'], $now);
    $this->a->refresh();
    $role = Role::query()->whereNull('tenant_id')->where('name', 'hr')->sole();
    $role->revokePermissionTo('view-recruitment');
    resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    $scope = assistantScopeIn($this->a);

    expect(array_keys(recruitmentFactsOf($scope)))->toBe(['onboarding.pending_documents', 'invite.onboarding'])
        ->and(array_column(toolCard(GetRecruitmentStatus::class, $scope)['rows'], 'title'))->toBe(['1 ingreso con documentos pendientes']);

    $role->givePermissionTo('view-recruitment');
    $role->revokePermissionTo('view-onboarding');
    resolve(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(recruitmentFactsOf(assistantScopeIn($this->a)))->not->toHaveKey('onboarding.pending_documents')->toHaveKey('recruitment.offers_unanswered');

    $role->revokePermissionTo('view-recruitment');
    resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    $scope = assistantScopeIn($this->a);

    expect(recruitmentFactsOf($scope))->toBe([])
        ->and(toolCard(GetRecruitmentStatus::class, $scope))->toMatchArray(['rows' => [], 'next' => null]);
});
