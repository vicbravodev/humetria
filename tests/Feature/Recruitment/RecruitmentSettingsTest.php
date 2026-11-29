<?php

declare(strict_types=1);

use App\Modules\Assistant\Models\TenantAiSettings;
use App\Modules\Recruitment\Actions\ArchiveCatalogEntry;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\SaveCatalogEntry;
use App\Modules\Recruitment\Actions\SavePipelineTemplate;
use App\Modules\Recruitment\Actions\UpdateRecruitmentSettings;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\SystemSource;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\PipelineTemplate;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\RejectionReason;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Support\RecruitmentDefaults;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\ApplicationFactory;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

mutates(EnsureRecruitmentDefaults::class, UpdateRecruitmentSettings::class, SaveCatalogEntry::class, ArchiveCatalogEntry::class, SavePipelineTemplate::class, App\Modules\Recruitment\Support\SettingsChanges::class);

beforeEach(function (): void {
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'legal_name' => 'Aceros del Norte, S.A. de C.V.', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
});

/** Opens the settings of the company signed in, on one tab. */
function openRecruitmentSettings(object $test, string $tab = 'general'): Illuminate\Testing\TestResponse
{
    return $test->get(route('tenant.recruitment.settings.show', [$test->a, 'tab' => $tab]));
}

/** The seven stages of the «Estándar» pipeline, as the form sends them. */
function standardStages(): array
{
    return [
        ['name' => 'Postulación', 'type' => 'applied'],
        ['name' => 'Filtro', 'type' => 'screening'],
        ['name' => 'Entrevista con RH', 'type' => 'interview'],
        ['name' => 'Entrevista con el área', 'type' => 'interview'],
        ['name' => 'Evaluación', 'type' => 'assessment'],
        ['name' => 'Oferta', 'type' => 'offer'],
        ['name' => 'Contratado', 'type' => 'hired'],
    ];
}

it('two first visits at once seed the catalogs once: the visit that did not write the settings seeds nothing', function (): void {
    workIn($this->a);
    $other = null;
    Illuminate\Support\Facades\Event::listen(Illuminate\Database\Events\TransactionBeginning::class, function () use (&$other): void {
        // The other visit writes the settings between this one's look and its own write.
        $other ??= RecruitmentSetting::query()->create([
            'tenant_id' => $this->a->id, ...RecruitmentDefaults::SETTINGS, 'privacy_notice' => 'Aviso de la otra visita', 'privacy_notice_version' => 1,
            'non_discrimination_statement' => RecruitmentDefaults::NON_DISCRIMINATION, 'email_templates' => RecruitmentDefaults::emailTemplates(),
        ]);
    });

    $setting = resolve(EnsureRecruitmentDefaults::class)->handle();

    expect($setting->privacy_notice)->toBe('Aviso de la otra visita')
        ->and(RecruitmentSetting::query()->count())->toBe(1)
        ->and(RejectionReason::query()->count())->toBe(0)
        ->and(PipelineTemplate::query()->count())->toBe(0);
});

it('adds a template the company never had, keeping the ones it wrote', function (): void {
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $mine = ['subject' => 'Mi asunto', 'body' => 'Mi texto'];
    RecruitmentSetting::query()->update(['email_templates' => json_encode(['received' => $mine])]);

    $templates = resolve(EnsureRecruitmentDefaults::class)->handle()->email_templates;

    expect($templates['received'])->toEqual($mine)
        ->and(RecruitmentSetting::query()->sole()->email_templates)->toEqual($templates)
        ->and(array_keys($templates))->toEqualCanonicalizing(array_keys(RecruitmentDefaults::emailTemplates()))
        ->and($templates['offer'])->toEqual(RecruitmentDefaults::emailTemplates()['offer']);
});

it('first visit seeds defaults once', function (): void {
    openRecruitmentSettings($this)->assertOk();
    openRecruitmentSettings($this)->assertOk();
    workIn($this->a);

    $setting = RecruitmentSetting::query()->sole();
    $template = PipelineTemplate::query()->sole();

    expect($setting->only(['retention_months', 'talent_pool_months', 'block_days', 'rejection_delay_hours', 'offers_always_need_approval', 'ai_enabled', 'privacy_notice_version']))
        ->toBe(['retention_months' => 6, 'talent_pool_months' => 24, 'block_days' => 30, 'rejection_delay_hours' => 24, 'offers_always_need_approval' => false, 'ai_enabled' => true, 'privacy_notice_version' => 1])
        ->and($setting->privacy_notice)->toContain('Aceros del Norte, S.A. de C.V.')->toContain('Aceros del Norte')
        ->and($setting->non_discrimination_statement)->toBe(RecruitmentDefaults::NON_DISCRIMINATION)
        // jsonb keeps its keys in its own order.
        ->and(array_keys($setting->email_templates))->toEqualCanonicalizing(['received', 'stage_changed', 'interview', 'rejected', 'offer', 'talent_pool_renewal', 'data_request_answered'])
        ->and(RejectionReason::query()->orderBy('position')->pluck('name')->all())->toBe([
            'No cumple requisitos indispensables', 'Experiencia insuficiente', 'Expectativa salarial fuera de rango', 'Eligió a otra persona',
            'El candidato no respondió', 'No se presentó a la entrevista', 'El candidato declinó', 'Vacante cancelada',
        ])
        ->and(Source::query()->orderBy('position')->pluck('name')->all())->toBe([
            'Página de empleos', 'Recomendación de empleado', 'OCC Mundial', 'Computrabajo', 'Indeed', 'LinkedIn', 'Redes sociales',
            'Bolsa de universidad', 'Candidato interno', 'Agencia', 'Otra',
        ])
        ->and([$template->name, $template->is_default])->toBe(['Estándar', true])
        ->and(PipelineStage::query()->orderBy('position')->get()->map(fn (PipelineStage $stage): array => ['name' => $stage->name, 'type' => $stage->type->value])->all())->toBe(standardStages());
});

it('never brings back a default the company renamed', function (): void {
    openRecruitmentSettings($this, 'catalogs');
    workIn($this->a);
    $agency = Source::query()->where('name', 'Agencia')->sole();

    $this->put(route('tenant.recruitment.settings.catalogs.update', [$this->a, 'sources', $agency->id]), ['name' => 'Agencia de colocación'])->assertSessionHasNoErrors();
    openRecruitmentSettings($this, 'catalogs');

    expect(Source::query()->where('name', 'Agencia')->exists())->toBeFalse()
        ->and(Source::query()->count())->toBe(11);
});

it('seeds each company its own catalogs', function (): void {
    openRecruitmentSettings($this);
    $b = Tenant::factory()->create();
    $this->actingAs(memberOf($b, TenantRole::Owner))->get(route('tenant.recruitment.settings.show', $b))->assertOk();

    expect(Source::query()->withoutGlobalScopes()->where('tenant_id', $b->id)->count())->toBe(11)
        ->and(Source::query()->withoutGlobalScopes()->where('tenant_id', $this->a->id)->count())->toBe(11);
});

it('retention between 1 and 60 months', function (int $months, bool $accepted): void {
    openRecruitmentSettings($this);
    $response = $this->patch(route('tenant.recruitment.settings.update', $this->a), ['retention_months' => $months]);
    workIn($this->a);

    $accepted ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('retention_months');
    expect(RecruitmentSetting::query()->sole()->retention_months)->toBe($accepted ? $months : 6);
})->with(['none' => [0, false], 'one' => [1, true], 'sixty' => [60, true], 'sixty-one' => [61, false]]);

it('talent pool between 6 and 60 months', function (int $months, bool $accepted): void {
    openRecruitmentSettings($this);
    $response = $this->patch(route('tenant.recruitment.settings.update', $this->a), ['talent_pool_months' => $months]);
    workIn($this->a);

    $accepted ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('talent_pool_months');
    expect(RecruitmentSetting::query()->sole()->talent_pool_months)->toBe($accepted ? $months : 24);
})->with(['five' => [5, false], 'six' => [6, true], 'sixty' => [60, true], 'sixty-one' => [61, false]]);

it('rejection email waits between 0 and 72 hours', function (int $hours, bool $accepted): void {
    openRecruitmentSettings($this);
    $response = $this->patch(route('tenant.recruitment.settings.update', $this->a), ['rejection_delay_hours' => $hours]);
    workIn($this->a);

    $accepted ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('rejection_delay_hours');
    expect(RecruitmentSetting::query()->sole()->rejection_delay_hours)->toBe($accepted ? $hours : 24);
})->with(['negative' => [-1, false], 'right away' => [0, true], 'three days' => [72, true], 'more' => [73, false]]);

it('changes one setting without touching the others', function (): void {
    openRecruitmentSettings($this);
    $this->patch(route('tenant.recruitment.settings.update', $this->a), ['offers_always_need_approval' => true, 'ai_enabled' => false])->assertSessionHasNoErrors();
    workIn($this->a);

    expect(RecruitmentSetting::query()->sole()->only(['offers_always_need_approval', 'ai_enabled', 'retention_months', 'talent_pool_months']))
        ->toBe(['offers_always_need_approval' => true, 'ai_enabled' => false, 'retention_months' => 6, 'talent_pool_months' => 24]);
});

it('raises the version of the privacy notice only when its text changes', function (): void {
    openRecruitmentSettings($this);
    workIn($this->a);
    $notice = RecruitmentSetting::query()->sole()->privacy_notice;

    $this->patch(route('tenant.recruitment.settings.update', $this->a), ['privacy_notice' => $notice])->assertSessionHasNoErrors();
    expect(RecruitmentSetting::query()->sole()->privacy_notice_version)->toBe(1);

    $this->patch(route('tenant.recruitment.settings.update', $this->a), ['privacy_notice' => $notice."\n\nÚltima actualización: noviembre de 2026."])->assertSessionHasNoErrors();
    expect(RecruitmentSetting::query()->sole()->only(['privacy_notice_version']))->toBe(['privacy_notice_version' => 2]);
});

it('refuses an empty privacy notice', function (): void {
    openRecruitmentSettings($this);

    $this->patch(route('tenant.recruitment.settings.update', $this->a), ['privacy_notice' => '  '])->assertSessionHasErrors('privacy_notice');
});

it('a pipeline template must keep exactly one applied and one hired stage, first and last', function (Closure $stages): void {
    openRecruitmentSettings($this, 'process');
    workIn($this->a);
    $template = PipelineTemplate::query()->sole();

    $this->put(route('tenant.recruitment.settings.pipelines.update', [$this->a, $template->id]), ['name' => 'Estándar', 'stages' => $stages()])
        ->assertSessionHasErrors('stages');
    expect(PipelineStage::query()->count())->toBe(7);
})->with([
    'without applied' => [fn (): array => array_slice(standardStages(), 1)],
    'without hired' => [fn (): array => array_slice(standardStages(), 0, 6)],
    'two applied' => [fn (): array => [['name' => 'Otra postulación', 'type' => 'applied'], ...standardStages()]],
    'two hired' => [fn (): array => [...standardStages(), ['name' => 'Otra contratación', 'type' => 'hired']]],
    'applied not first' => [fn (): array => [standardStages()[1], standardStages()[0], ...array_slice(standardStages(), 2)]],
    'hired not last' => [fn (): array => [...array_slice(standardStages(), 0, 5), standardStages()[6], standardStages()[5]]],
]);

it('replaces the stages of a template in the order sent', function (): void {
    openRecruitmentSettings($this, 'process');
    workIn($this->a);
    $template = PipelineTemplate::query()->sole();
    $stages = [['name' => 'Postulación', 'type' => 'applied'], ['name' => 'Entrevista', 'type' => 'interview', 'notify_candidate' => '1'], ['name' => 'Contratado', 'type' => 'hired']];

    $this->put(route('tenant.recruitment.settings.pipelines.update', [$this->a, $template->id]), ['name' => 'Rápido', 'stages' => $stages])->assertSessionHasNoErrors();

    expect($template->refresh()->name)->toBe('Rápido')
        ->and(PipelineStage::query()->orderBy('position')->get()->map(fn (PipelineStage $stage): array => [$stage->name, $stage->type, $stage->notify_candidate])->all())
        ->toBe([['Postulación', StageType::Applied, false], ['Entrevista', StageType::Interview, true], ['Contratado', StageType::Hired, false]]);
});

it('reports a stage without a name on its own field', function (): void {
    openRecruitmentSettings($this, 'process');
    workIn($this->a);
    $template = PipelineTemplate::query()->sole();
    $stages = [['name' => 'Postulación', 'type' => 'applied'], ['name' => ' ', 'type' => 'interview'], ['name' => 'Contratado', 'type' => 'hired']];

    $this->put(route('tenant.recruitment.settings.pipelines.update', [$this->a, $template->id]), ['name' => 'Estándar', 'stages' => $stages])
        ->assertSessionHasErrors(['stages.1.name' => 'Escribe el nombre de la etapa.']);
});

it('archiving a reason in use keeps history', function (): void {
    openRecruitmentSettings($this, 'catalogs');
    workIn($this->a);
    $reason = RejectionReason::query()->where('name', 'Experiencia insuficiente')->sole();
    $application = ApplicationFactory::new()->rejected()->createOne(['tenant_id' => $this->a->id, 'rejection_reason_id' => $reason->id]);

    $this->post(route('tenant.recruitment.settings.catalogs.archive', [$this->a, 'rejection-reasons', $reason->id]))->assertSessionHasNoErrors();

    expect($reason->refresh()->archived_at)->not->toBeNull()
        ->and(Application::query()->findOrFail($application->id)->rejection_reason_id)->toBe($reason->id);
});

it('marks the sources the platform looks up, whatever their name', function (): void {
    openRecruitmentSettings($this);
    workIn($this->a);

    expect(Source::system(SystemSource::CareersPage)->name)->toBe('Página de empleos')
        ->and(Source::system(SystemSource::InternalCandidate)->name)->toBe('Candidato interno')
        ->and(Source::query()->whereNotNull('system_key')->count())->toBe(2);
});

it('never renames a system source', function (): void {
    openRecruitmentSettings($this, 'catalogs');
    workIn($this->a);
    $careers = Source::system(SystemSource::CareersPage);

    $this->put(route('tenant.recruitment.settings.catalogs.update', [$this->a, 'sources', $careers->id]), ['name' => 'Nuestra página'])->assertSessionHasErrors('name');

    expect($careers->refresh()->name)->toBe('Página de empleos');
});

it('never archives a system source', function (): void {
    openRecruitmentSettings($this, 'catalogs');
    workIn($this->a);
    $internal = Source::system(SystemSource::InternalCandidate);

    $this->post(route('tenant.recruitment.settings.catalogs.archive', [$this->a, 'sources', $internal->id]))->assertSessionHasErrors('name');

    expect($internal->refresh()->archived_at)->toBeNull();
});

it('keeps one system source of a kind per company in the database', function (): void {
    openRecruitmentSettings($this);
    workIn($this->a);

    expect(fn () => Source::query()->create(['tenant_id' => $this->a->id, 'name' => 'Otra página', 'system_key' => SystemSource::CareersPage]))
        ->toThrow(Illuminate\Database\UniqueConstraintViolationException::class);
});

it('tells the page which sources are fixed', function (): void {
    openRecruitmentSettings($this, 'catalogs')->assertInertia(fn (Assert $page) => $page
        ->where('sources.data.0.system', true)
        ->where('sources.data.1.system', false)
        ->where('reasons.data.0.system', false));
});

it('adds an entry at the end of its catalog and refuses a repeated name in any case', function (): void {
    openRecruitmentSettings($this, 'catalogs');
    workIn($this->a);

    $this->post(route('tenant.recruitment.settings.catalogs.store', [$this->a, 'sources']), ['name' => 'Feria de empleo'])->assertSessionHasNoErrors();
    $this->post(route('tenant.recruitment.settings.catalogs.store', [$this->a, 'sources']), ['name' => 'linkedin'])->assertSessionHasErrors('name');
    $this->post(route('tenant.recruitment.settings.catalogs.store', [$this->a, 'rejection-reasons']), ['name' => ' '])->assertSessionHasErrors('name');

    expect(Source::query()->orderByDesc('position')->value('name'))->toBe('Feria de empleo')
        ->and(Source::query()->count())->toBe(12);
});

it('an unknown template variable is rejected', function (): void {
    openRecruitmentSettings($this, 'emails');

    $this->put(route('tenant.recruitment.settings.emails.update', [$this->a, 'received']), ['subject' => 'Recibimos su postulación', 'body' => 'Hola {{candidato}}, su sueldo será {{salario}}.'])
        ->assertSessionHasErrors('body');
    $this->put(route('tenant.recruitment.settings.emails.update', [$this->a, 'received']), ['subject' => '{{ puesto }}', 'body' => 'Hola.'])
        ->assertSessionHasErrors('subject');
    $this->put(route('tenant.recruitment.settings.emails.update', [$this->a, 'received']), ['subject' => 'Su postulación a {{vacante}}', 'body' => 'Hola {{candidato}}, gracias por postularse en {{ empresa }}.'])
        ->assertSessionHasNoErrors();
    workIn($this->a);

    expect(RecruitmentSetting::query()->sole()->email_templates['received'])->toEqual(['subject' => 'Su postulación a {{vacante}}', 'body' => 'Hola {{candidato}}, gracias por postularse en {{ empresa }}.']);
});

it('answers 404 for an email type that does not exist', function (): void {
    $this->put('/admin/acme/recruitment/settings/emails/welcome', ['subject' => 'Hola', 'body' => 'Hola.'])->assertNotFound();
});

it('viewer gets 403 before validation and reads the settings', function (): void {
    openRecruitmentSettings($this);
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));

    $this->patch(route('tenant.recruitment.settings.update', $this->a), ['retention_months' => 0])->assertForbidden()->assertSessionHasNoErrors();
    openRecruitmentSettings($this)->assertOk()->assertInertia(fn (Assert $page) => $page->component('recruitment/settings')->where('canManage', false));
});

it('lets the recruiter read the settings and change none', function (): void {
    $this->actingAs(memberOf($this->a, TenantRole::Recruiter));

    openRecruitmentSettings($this)->assertOk();
    $this->patch(route('tenant.recruitment.settings.update', $this->a), ['retention_months' => 12])->assertForbidden();
});

it("company B cannot edit A's catalog (404)", function (): void {
    openRecruitmentSettings($this);
    workIn($this->a);
    $reason = RejectionReason::query()->where('name', 'No cumple requisitos indispensables')->sole();
    $template = PipelineTemplate::query()->sole();
    $b = Tenant::factory()->create();
    $this->actingAs(memberOf($b, TenantRole::Owner));

    $this->put(route('tenant.recruitment.settings.catalogs.update', [$b, 'rejection-reasons', $reason->id]), ['name' => 'Otro'])->assertNotFound();
    $this->post(route('tenant.recruitment.settings.catalogs.archive', [$b, 'rejection-reasons', $reason->id]))->assertNotFound();
    $this->put(route('tenant.recruitment.settings.pipelines.update', [$b, $template->id]), ['name' => 'Otro', 'stages' => standardStages()])->assertNotFound();

    expect($reason->refresh()->only(['name', 'archived_at']))->toBe(['name' => 'No cumple requisitos indispensables', 'archived_at' => null]);
});

it('answers 404 to a company without the module', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config()->string('app.display_timezone')));

    openRecruitmentSettings($this)->assertNotFound();
});

it('answers 404 to a union, which does not recruit', function (): void {
    $union = Tenant::factory()->union()->create();
    $this->actingAs(memberOf($union, TenantRole::Owner))->get(route('tenant.recruitment.settings.show', $union))->assertNotFound();
});

it('writes recruitment.settings_updated', function (): void {
    openRecruitmentSettings($this);
    $lines = [];
    Log::listen(function (MessageLogged $logged) use (&$lines): void {
        $lines[] = [$logged->message, $logged->context];
    });

    $this->patch(route('tenant.recruitment.settings.update', $this->a), ['retention_months' => 12, 'privacy_notice' => 'Aviso secreto de Aceros.'])->assertSessionHasNoErrors();

    $updated = array_values(array_filter($lines, fn (array $line): bool => $line[0] === 'recruitment.settings_updated'));
    expect($updated)->toHaveCount(1)
        ->and($updated[0][1]['fields'])->toEqualCanonicalizing(['retention_months', 'privacy_notice'])
        ->and(json_encode($lines))->not->toContain('Aviso secreto');
});

it('sends the settings, the catalogs as pages and whether the AI can help', function (): void {
    TenantAiSettings::factory()->create(['tenant_id' => $this->a->id, 'enabled' => false]);

    openRecruitmentSettings($this, 'catalogs')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('recruitment/settings')
        ->where('tab', 'catalogs')
        ->where('canManage', true)
        ->where('aiAvailable', false)
        ->where('settings.aiEnabled', true)
        ->where('settings.retentionMonths', 6)
        ->where('counts', ['reasons' => 8, 'sources' => 11, 'hiringManagers' => 0])
        ->has('reasons.data', 8)
        ->has('sources.data', 11)
        ->where('sources.data.0.name', 'Página de empleos')
        ->where('sources.data.0.archived', false)
        ->has('emails', 7)
        ->where('pipeline.name', 'Estándar')
        ->has('pipeline.stages', 7));
});

it('falls back to the first tab for an unknown one', function (): void {
    openRecruitmentSettings($this, 'hiring-managers')->assertInertia(fn (Assert $page) => $page->where('tab', 'general'));
});
