<?php

declare(strict_types=1);

use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\EmploymentType;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Enums\WorkMode;
use App\Modules\Recruitment\Http\Middleware\ResolveCareersTenant;
use App\Modules\Recruitment\Models\CareersLocation;
use App\Modules\Recruitment\Models\CareersPage;
use App\Modules\Recruitment\Models\CareersPagePhoto;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyQuestion;
use App\Modules\Recruitment\Support\AddressKey;
use App\Modules\Recruitment\Support\CareersBoard;
use App\Modules\Recruitment\Support\CareersSeo;
use App\Modules\Recruitment\Support\JobAd;
use App\Modules\Recruitment\Support\PublicVacancies;
use App\Modules\Recruitment\Support\RecruitmentDefaults;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

mutates(ResolveCareersTenant::class, CareersBoard::class, CareersSeo::class, PublicVacancies::class, JobAd::class, AddressKey::class, RecruitmentDefaults::class);

beforeEach(function (): void {
    Storage::fake(config()->string('filesystems.careers_images'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme Industrial']);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(workCenterForm(['name' => 'CEDIS Escobedo', 'municipality' => 'General Escobedo', 'state' => 'NLE', 'postal_code' => '66050']));
});

/** An open public vacancy of the company with everything its page shows. */
function careersVacancy(Tenant $tenant, array $attributes = []): Vacancy
{
    return Vacancy::factory()->open()->create([
        'tenant_id' => $tenant->id,
        'title' => 'Técnico de mantenimiento eléctrico',
        'slug' => 'tecnico-de-mantenimiento-electrico',
        'area' => 'Mantenimiento',
        'work_mode' => WorkMode::Onsite,
        'employment_type' => EmploymentType::FullTime,
        'salary_min_cents' => 1_800_000,
        'salary_max_cents' => 2_200_000,
        'salary_unit' => 'MONTH',
        'description' => 'Mantenga en marcha los montacargas y los tableros del CEDIS.',
        'schedule' => 'Turnos rotativos de 8 horas',
        'contract_type' => 'indefinite',
        'probation_days' => 30,
        'published_at' => CarbonImmutable::parse('2026-10-28 15:00:00'),
        ...$attributes,
    ]);
}

function careersUrl(string $company = 'acme', ?string $vacancy = null): string
{
    return $vacancy === null ? "/empleos/{$company}" : "/empleos/{$company}/{$vacancy}";
}

it('lists only open vacancies of that company with audience external or both', function (): void {
    careersVacancy($this->tenant, ['title' => 'Pública', 'slug' => 'publica']);
    careersVacancy($this->tenant, ['title' => 'Pública e interna', 'slug' => 'publica-e-interna', 'audience' => VacancyAudience::Both]);
    careersVacancy($this->tenant, ['title' => 'Solo interna', 'slug' => 'solo-interna', 'audience' => VacancyAudience::Internal]);
    careersVacancy($this->tenant, ['title' => 'En pausa', 'slug' => 'en-pausa', 'status' => VacancyStatus::Paused]);
    careersVacancy($this->tenant, ['title' => 'Borrador', 'slug' => 'borrador', 'status' => VacancyStatus::Draft, 'published_at' => null]);
    careersVacancy($this->tenant, ['title' => 'Cerrada', 'slug' => 'cerrada', 'status' => VacancyStatus::Closed]);
    careersVacancy(Tenant::factory()->create(), ['title' => 'De otra empresa', 'slug' => 'otra']);

    $this->get(careersUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('recruitment/public/careers')
        ->where('company', 'Acme Industrial')
        ->where('openCount', 2)
        ->where('vacancies.total', 2)
        ->where('vacancies.data', fn ($rows): bool => collect($rows)->pluck('title')->sort()->values()->all() === ['Pública', 'Pública e interna']));
});

it('reads the profile of a center once for every vacancy of the page in it', function (): void {
    careersVacancy($this->tenant, ['work_center_id' => $this->plant->id]);
    careersVacancy($this->tenant, ['title' => 'Almacenista', 'slug' => 'almacenista', 'work_center_id' => $this->plant->id]);
    $real = resolve(App\Modules\Tenancy\Contracts\WorkCenters::class);
    $counted = Mockery::mock(App\Modules\Tenancy\Contracts\WorkCenters::class);
    $counted->shouldReceive('profile')->once()->andReturnUsing(fn (string $id) => $real->profile($id));
    $counted->shouldReceive('all')->andReturnUsing(fn () => $real->all());
    $counted->shouldReceive('states')->andReturnUsing(fn () => $real->states());
    app()->instance(App\Modules\Tenancy\Contracts\WorkCenters::class, $counted);

    $this->get(careersUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('vacancies.data.0.where', 'CEDIS Escobedo, General Escobedo')
        ->where('vacancies.data.1.where', 'CEDIS Escobedo, General Escobedo'));
});

it('shows each vacancy as a card with its place, mode, schedule, pay and link', function (): void {
    careersVacancy($this->tenant, ['work_center_id' => $this->plant->id]);

    $this->get(careersUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('vacancies.data.0', [
            'title' => 'Técnico de mantenimiento eléctrico',
            'url' => url('/empleos/acme/tecnico-de-mantenimiento-electrico'),
            'area' => 'Mantenimiento',
            'where' => 'CEDIS Escobedo, General Escobedo',
            'mode' => 'Presencial · Tiempo completo',
            'schedule' => 'Turnos rotativos de 8 horas',
            'pay' => "\$18,000.00\u{A0}MXN a \$22,000.00\u{A0}MXN al mes",
            'publishedOn' => 'Publicada el 28 de octubre',
        ]));
});

it('searches and filters the list on the server, a page at a time', function (): void {
    $north = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Apodaca']);
    careersVacancy($this->tenant, ['work_center_id' => $this->plant->id]);
    careersVacancy($this->tenant, ['title' => 'Operador de montacargas', 'slug' => 'operador', 'area' => 'Almacén', 'work_center_id' => $north->id]);
    careersVacancy($this->tenant, ['title' => 'Analista de nómina', 'slug' => 'analista', 'area' => 'Recursos Humanos', 'work_mode' => WorkMode::Hybrid]);

    $titles = fn (array $query): array => $this->get(careersUrl().'?'.http_build_query($query))->assertOk()->inertiaProps('vacancies.data');

    expect(array_column($titles(['q' => 'montacargas']), 'title'))->toBe(['Operador de montacargas'])
        ->and(array_column($titles(['center' => $this->plant->id]), 'title'))->toBe(['Técnico de mantenimiento eléctrico'])
        ->and(array_column($titles(['area' => 'Recursos Humanos']), 'title'))->toBe(['Analista de nómina'])
        ->and(array_column($titles(['mode' => 'hybrid']), 'title'))->toBe(['Analista de nómina'])
        ->and($titles(['center' => 'not-a-uuid']))->toHaveCount(3);

    $this->get(careersUrl().'?q=montacargas')->assertInertia(fn (Assert $page) => $page
        ->where('filters', ['q' => 'montacargas', 'center' => '', 'area' => '', 'mode' => ''])
        ->where('openCount', 3)
        ->where('options.centers', [['value' => $this->plant->id, 'label' => 'CEDIS Escobedo'], ['value' => $north->id, 'label' => 'Planta Apodaca']])
        ->where('options.areas', [['value' => 'Almacén', 'label' => 'Almacén'], ['value' => 'Mantenimiento', 'label' => 'Mantenimiento'], ['value' => 'Recursos Humanos', 'label' => 'Recursos Humanos']])
        ->where('options.modes', [['value' => 'onsite', 'label' => 'Presencial'], ['value' => 'hybrid', 'label' => 'Híbrida']])
        ->where('seo.canonical', url('/empleos/acme')));

    Vacancy::factory()->open()->count(12)->create(['tenant_id' => $this->tenant->id, 'title' => 'Ayudante general']);
    $this->get(careersUrl().'?page=2')->assertInertia(fn (Assert $page) => $page->where('vacancies.current_page', 2)->where('vacancies.total', 15)->has('vacancies.data', 3));
});

it('shows the company careers content, its process steps and only the testimonials published with consent', function (): void {
    CareersPage::factory()->create([
        'tenant_id' => $this->tenant->id,
        'headline' => 'Acero para Nuevo León',
        'pitch' => 'Somos 420 personas.',
        'facts' => [['value' => '420', 'label' => 'personas trabajan aquí']],
        'values' => [['icon' => 'shield', 'title' => 'La seguridad va primero', 'text' => 'Cada turno empieza con su plática.']],
        'benefits' => ['Aguinaldo de 30 días'],
        'steps' => [['title' => 'Se postula', 'text' => null, 'time' => 'Unos 5 minutos']],
        'testimonials' => [
            ['id' => 'a', 'text' => 'Entré como ayudante.', 'name' => 'Martha Rodríguez', 'role' => 'Coordinadora', 'tenure' => '9 años', 'consent_at' => '2026-11-01'],
            ['id' => 'b', 'text' => 'Sin permiso.', 'name' => 'Pedro Sin Permiso', 'role' => 'Operador', 'tenure' => null, 'consent_at' => null],
        ],
        'cover_path' => 'cover/x/portada.webp',
    ]);
    CareersPagePhoto::factory()->create(['tenant_id' => $this->tenant->id, 'path' => 'team/x/equipo.webp', 'caption' => 'El equipo en planta', 'position' => 1]);

    $response = $this->get(careersUrl())->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->where('page.headline', 'Acero para Nuevo León')
        ->where('page.pitch', 'Somos 420 personas.')
        ->where('page.cover', Storage::disk(config()->string('filesystems.careers_images'))->url('cover/x/portada.webp'))
        ->where('page.facts', [['value' => '420', 'label' => 'personas trabajan aquí']])
        ->where('page.values', [['icon' => 'shield', 'title' => 'La seguridad va primero', 'text' => 'Cada turno empieza con su plática.']])
        ->where('page.benefits', ['Aguinaldo de 30 días'])
        ->where('page.photos', [['url' => Storage::disk(config()->string('filesystems.careers_images'))->url('team/x/equipo.webp'), 'caption' => 'El equipo en planta']])
        ->where('page.testimonials', [['text' => 'Entré como ayudante.', 'name' => 'Martha Rodríguez', 'role' => 'Coordinadora', 'tenure' => '9 años']])
        ->where('page.steps', [['title' => 'Se postula', 'text' => null, 'time' => 'Unos 5 minutos']]));
    expect($response->getContent())->not->toContain('Pedro Sin Permiso');
});

it('empty sections are not rendered and no placeholder ever reaches the public page', function (): void {
    careersVacancy($this->tenant, ['schedule' => null, 'contract_type' => null, 'probation_days' => null]);

    $board = $this->get(careersUrl())->assertOk();
    $board->assertInertia(fn (Assert $page) => $page
        ->where('page', [
            'headline' => null, 'pitch' => null, 'cover' => null, 'facts' => [], 'values' => [], 'benefits' => [],
            'photos' => [], 'testimonials' => [], 'steps' => RecruitmentDefaults::CAREERS_STEPS,
        ]));
    // Reading the public page creates nothing: a crawler's visit leaves no careers page behind.
    expect(CareersPage::query()->withoutGlobalScopes()->count())->toBe(0);

    $vacancy = $this->get(careersUrl(vacancy: 'tecnico-de-mantenimiento-electrico'))->assertOk();
    $vacancy->assertInertia(fn (Assert $page) => $page
        ->where('cover', null)
        ->where('vacancy.facts.schedule', null)
        ->where('vacancy.facts.contract', null)
        ->where('vacancy.dailyTasks', [])
        ->where('vacancy.benefits', [])
        ->where('vacancy.required', [])
        ->where('vacancy.desirable', [])
        ->where('vacancy.where', null));

    foreach ([$board, $vacancy] as $response) {
        expect($response->getContent())->not->toContain('La sube la empresa')->not->toContain('Foto de');
    }
});

it('a closed or paused vacancy answers 410 with a friendly page', function (VacancyStatus $status): void {
    careersVacancy($this->tenant, ['status' => $status]);

    $this->get(careersUrl(vacancy: 'tecnico-de-mantenimiento-electrico'))
        ->assertStatus(410)
        ->assertInertia(fn (Assert $page) => $page
            ->component('recruitment/public/closed')
            ->where('company', 'Acme Industrial')
            ->where('title', 'Técnico de mantenimiento eléctrico')
            ->where('boardUrl', url('/empleos/acme')));
})->with([VacancyStatus::Closed, VacancyStatus::Paused]);

it('a draft never published answers 404 and says nothing of it: its title was never public', function (): void {
    careersVacancy($this->tenant, ['status' => VacancyStatus::Draft, 'published_at' => null, 'title' => 'Gerente secreto']);

    $response = $this->get(careersUrl(vacancy: 'tecnico-de-mantenimiento-electrico'))->assertNotFound();

    expect((string) $response->getContent())->not->toContain('Gerente secreto');
});

it('answers 404 for a vacancy that is only internal, unknown or of another company', function (string $case): void {
    $other = Tenant::factory()->create(['slug' => 'otra']);
    careersVacancy($this->tenant, ['slug' => 'interna', 'audience' => VacancyAudience::Internal]);
    careersVacancy($other, ['slug' => 'de-otra']);

    $slug = ['internal' => 'interna', 'unknown' => 'no-existe', 'other company' => 'de-otra'][$case];

    $this->get(careersUrl(vacancy: $slug))->assertNotFound();
})->with(['internal', 'unknown', 'other company']);

it('unknown company 404', function (): void {
    $this->get(careersUrl('no-existe'))->assertNotFound();
    $this->get(careersUrl('no-existe', 'tecnico'))->assertNotFound();
});

it('a company without Recruitment, or with it stopped, gets 404 on the list and the vacancy', function (string $case): void {
    careersVacancy($this->tenant);

    match ($case) {
        'without the module' => resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone'))),
        'suspended' => $this->tenant->forceFill(['restriction' => App\Modules\Tenancy\Enums\TenantRestriction::Suspended, 'restriction_reason' => 'Suspendida', 'restricted_at' => now()])->save(),
    };

    $this->get(careersUrl())->assertNotFound();
    $this->get(careersUrl(vacancy: 'tecnico-de-mantenimiento-electrico'))->assertNotFound();
})->with(['without the module', 'suspended']);

it('no session cookie is set', function (): void {
    config(['session.driver' => 'database']);
    careersVacancy($this->tenant);
    $before = DB::table('sessions')->count();
    $owner = memberOf($this->tenant, TenantRole::Owner);

    foreach ([careersUrl(), careersUrl(vacancy: 'tecnico-de-mantenimiento-electrico')] as $url) {
        $response = $this->actingAs($owner)->get($url)->assertOk();

        expect($response->headers->getCookies())->toBe([])
            ->and($response->headers->has('Set-Cookie'))->toBeFalse();
        $response->assertInertia(fn (Assert $page) => $page->missing('auth')->missing('tenant')->missing('errors'));
    }

    expect(DB::table('sessions')->count())->toBe($before);
});

it('X-Robots-Tag allows indexing in production only', function (): void {
    careersVacancy($this->tenant);
    careersVacancy($this->tenant, ['slug' => 'cerrada', 'status' => VacancyStatus::Closed]);

    expect($this->get(careersUrl())->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');

    app()->detectEnvironment(fn (): string => 'production');

    expect($this->get(careersUrl())->assertOk()->headers->has('X-Robots-Tag'))->toBeFalse()
        ->and($this->get(careersUrl(vacancy: 'tecnico-de-mantenimiento-electrico'))->assertOk()->headers->has('X-Robots-Tag'))->toBeFalse()
        ->and($this->get(careersUrl(vacancy: 'cerrada'))->assertStatus(410)->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
});

it('X-Robots-Tag keeps the demo company\'s careers pages out of search engines, even in production', function (): void {
    $demo = Tenant::factory()->demo()->create(['slug' => 'demo-alba']);
    careersVacancy($demo);
    careersVacancy($this->tenant);
    app()->detectEnvironment(fn (): string => 'production');

    expect($this->get(careersUrl('demo-alba'))->assertOk()->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
        ->and($this->get(careersUrl('demo-alba', 'tecnico-de-mantenimiento-electrico'))->assertOk()->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
        ->and($this->get(careersUrl())->assertOk()->headers->has('X-Robots-Tag'))->toBeFalse()
        ->and($this->get(careersUrl(vacancy: 'tecnico-de-mantenimiento-electrico'))->assertOk()->headers->has('X-Robots-Tag'))->toBeFalse();
});

it('the page shows the non-discrimination statement and the salary range', function (): void {
    careersVacancy($this->tenant, ['work_center_id' => $this->plant->id]);

    $this->get(careersUrl(vacancy: 'tecnico-de-mantenimiento-electrico'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('recruitment/public/vacancy')
        ->where('statement', RecruitmentDefaults::NON_DISCRIMINATION)
        ->where('vacancy.facts', [
            'salary' => "\$18,000.00\u{A0}MXN a \$22,000.00\u{A0}MXN",
            'salaryUnit' => 'al mes, antes de impuestos',
            'place' => 'CEDIS Escobedo, General Escobedo, Nuevo León',
            'schedule' => 'Turnos rotativos de 8 horas',
            'mode' => 'Presencial · Tiempo completo',
            'contract' => 'Por tiempo indeterminado, con 30 días de prueba',
        ]));

    $this->get(careersUrl())->assertInertia(fn (Assert $page) => $page->where('statement', RecruitmentDefaults::NON_DISCRIMINATION));
});

it('shows the vacancy page with its tasks, requirements, benefits, place and the process with its own steps', function (): void {
    $vacancy = careersVacancy($this->tenant, [
        'work_center_id' => $this->plant->id,
        'daily_tasks' => ['Revisar tableros.'],
        'benefits' => ['Vales de despensa'],
        'reports_to' => 'Jefe de mantenimiento',
        'team_size' => 12,
        'extra_steps' => [['title' => 'Prueba práctica', 'time' => 'Unos 30 minutos']],
        'ai_enabled' => true,
    ]);
    JobCriterion::factory()->create(['tenant_id' => $this->tenant->id, 'vacancy_id' => $vacancy->id, 'text' => 'Constancia DC-3', 'kind' => CriterionKind::Required, 'position' => 1]);
    JobCriterion::factory()->create(['tenant_id' => $this->tenant->id, 'vacancy_id' => $vacancy->id, 'text' => 'Manejo de PLC', 'kind' => CriterionKind::Preferred, 'position' => 2]);
    CareersLocation::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'public_address' => 'Av. Las Torres 1200', 'how_to_get_there' => 'Transporte desde el Metro.', 'photo_path' => 'location/x/cedis.webp']);
    VacancyQuestion::factory()->create(['tenant_id' => $this->tenant->id, 'vacancy_id' => $vacancy->id, 'text' => '¿Puede rolar turnos?', 'position' => 1]);
    RecruitmentSetting::factory()->create(['tenant_id' => $this->tenant->id, 'ai_enabled' => true, 'talent_pool_months' => 24, 'privacy_notice' => 'Aviso de Acme.']);
    $disk = Storage::disk(config()->string('filesystems.careers_images'));

    $this->get(careersUrl(vacancy: 'tecnico-de-mantenimiento-electrico'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('company', 'Acme Industrial')
        ->where('boardUrl', url('/empleos/acme'))
        ->where('cover', $disk->url('location/x/cedis.webp'))
        ->where('vacancy.title', 'Técnico de mantenimiento eléctrico')
        ->where('vacancy.area', 'Mantenimiento')
        ->where('vacancy.publishedOn', 'Publicada el 28 de octubre')
        ->where('vacancy.summary', 'Mantenga en marcha los montacargas y los tableros del CEDIS.')
        ->where('vacancy.dailyTasks', ['Revisar tableros.'])
        ->where('vacancy.required', ['Constancia DC-3'])
        ->where('vacancy.desirable', ['Manejo de PLC'])
        ->where('vacancy.benefits', ['Vales de despensa'])
        ->where('vacancy.where', ['photo' => null, 'address' => 'Av. Las Torres 1200', 'howToGetThere' => 'Transporte desde el Metro.', 'reportsTo' => 'Jefe de mantenimiento', 'team' => '12 personas'])
        ->where('vacancy.steps', [
            ...array_slice(RecruitmentDefaults::CAREERS_STEPS, 0, 3),
            ['title' => 'Prueba práctica', 'text' => null, 'time' => 'Unos 30 minutos'],
            RecruitmentDefaults::CAREERS_STEPS[3],
        ])
        ->where('vacancy.url', url('/empleos/acme/tecnico-de-mantenimiento-electrico'))
        ->where('share.whatsapp', 'https://wa.me/?text='.rawurlencode('Técnico de mantenimiento eléctrico en Acme Industrial: '.url('/empleos/acme/tecnico-de-mantenimiento-electrico')))
        ->where('form.ai', true)
        ->where('form.talentPool', '2 años')
        ->where('form.questions.0.text', '¿Puede rolar turnos?')
        ->has('form.sources')
        ->where('privacyNotice', 'Aviso de Acme.'));
});

it('JSON-LD and Open Graph title and description are in the page for crawlers, with the CSP nonce', function (): void {
    careersVacancy($this->tenant, ['work_center_id' => $this->plant->id]);

    $html = (string) $this->get(careersUrl(vacancy: 'tecnico-de-mantenimiento-electrico'))->assertOk()->getContent();

    expect($html)->toContain('<meta data-inertia="og-title" property="og:title" content="Técnico de mantenimiento eléctrico">')
        ->toContain("<meta data-inertia=\"og-description\" property=\"og:description\" content=\"Acme Industrial busca Técnico de mantenimiento eléctrico en CEDIS Escobedo, General Escobedo. \$18,000.00\u{A0}MXN a \$22,000.00\u{A0}MXN al mes. Postúlese en línea.\">")
        ->toContain('<meta data-inertia="og-site-name" property="og:site_name" content="Acme Industrial">')
        ->toMatch('/<script data-inertia="json-ld" type="application\/ld\+json"\s+nonce="[^"]+"\s*>\{"@context":"https:\/\/schema.org","@type":"JobPosting"/');

    // The list of vacancies is no job posting (Google forbids the markup on lists): it names the company.
    expect((string) $this->get(careersUrl())->getContent())->toContain('"@type":"Organization"')->not->toContain('JobPosting');
});

it('cannot be closed early by text the company wrote that carries a script tag', function (): void {
    careersVacancy($this->tenant, ['title' => 'Técnico </script><b>x</b>', 'description' => 'Hola </script><script>alert(1)</script>']);

    $html = (string) $this->get(careersUrl(vacancy: 'tecnico-de-mantenimiento-electrico'))->assertOk()->getContent();
    preg_match('#<script data-inertia="json-ld" type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $match);
    $jsonLd = json_decode($match[1] ?? '', true);

    expect($html)->not->toContain('</script><b>')->not->toContain('</script><script>alert(1)')
        ->and($jsonLd['title'] ?? null)->toBe('Técnico </script><b>x</b>');
});

it('copy-ad text has no HTML', function (): void {
    $vacancy = careersVacancy($this->tenant, [
        'work_center_id' => $this->plant->id,
        'description' => "<p>Mantenga los <b>tableros</b> &amp; las bandas.</p>\n<script>alert(1)</script>",
        'daily_tasks' => ['<i>Revisar</i> tableros.'],
        'benefits' => ['Vales de despensa'],
    ]);
    JobCriterion::factory()->create(['tenant_id' => $this->tenant->id, 'vacancy_id' => $vacancy->id, 'text' => 'Constancia <u>DC-3</u>', 'kind' => CriterionKind::Required, 'position' => 1]);
    workIn($this->tenant);

    $text = resolve(JobAd::class)->text($vacancy);

    expect($text)->not->toMatch('/<[^>]+>/')
        ->not->toContain('&amp;')
        ->toContain('Técnico de mantenimiento eléctrico')
        ->toContain('Acme Industrial')
        ->toContain('Mantenga los tableros & las bandas.')
        ->toContain("\$18,000.00\u{A0}MXN a \$22,000.00\u{A0}MXN al mes")
        ->toContain('CEDIS Escobedo, General Escobedo, Nuevo León')
        ->toContain('- Revisar tableros.')
        ->toContain('- Constancia DC-3')
        ->toContain('- Vales de despensa')
        ->toContain(RecruitmentDefaults::NON_DISCRIMINATION)
        ->toContain('Postúlese en: '.url('/empleos/acme/tecnico-de-mantenimiento-electrico'));
});

it('stops a flood from one address after its limit, keyed by a hash of the address, without affecting another', function (): void {
    RateLimiter::for('careers-view', fn (Illuminate\Http\Request $request) => Illuminate\Cache\RateLimiting\Limit::perHour(2)->by(AddressKey::for($request)));

    foreach (range(1, 2) as $ignored) {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])->get(careersUrl())->assertOk();
    }

    $stopped = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])->get(careersUrl())->assertStatus(429);
    expect($stopped->headers->getCookies())->toBe([])
        ->and(AddressKey::for(Illuminate\Http\Request::create('/', server: ['REMOTE_ADDR' => '198.51.100.1'])))->not->toContain('198.51.100.1')->toStartWith('careers:');
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.2'])->get(careersUrl())->assertOk();
});

it('tells what happens after applying, as the company has not written it yet, and the statement word for word', function (): void {
    careersVacancy($this->tenant);

    $this->get(careersUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('page.steps', [
            ['title' => 'Se postula', 'text' => 'Desde su celular: su CV y unas preguntas del puesto.', 'time' => 'Unos 5 minutos'],
            ['title' => 'Revisamos su postulación', 'text' => 'Una persona de RH la lee y le responde, sea sí o no.', 'time' => 'En 5 días hábiles o menos'],
            ['title' => 'Entrevista', 'text' => 'Con RH y con el jefe del área, en el centro de trabajo o por videollamada.', 'time' => 'Unos 45 minutos'],
            ['title' => 'Oferta e ingreso', 'text' => 'Le enviamos la oferta por escrito. Si acepta, sube sus documentos en línea.', 'time' => 'En la semana siguiente'],
        ]));
    $this->get(careersUrl(vacancy: 'tecnico-de-mantenimiento-electrico'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('statement', 'No discriminamos por origen étnico o nacional, género, edad, discapacidad, condición social, condiciones de salud, religión, '
            .'opiniones, preferencias sexuales, estado civil ni por cualquier otro motivo que atente contra la dignidad de las personas. Nunca pedimos '
            .'certificado de no embarazo ni prueba de VIH para contratar a alguien ni para que conserve su empleo.'));
});

it('lists twelve vacancies a page', function (): void {
    foreach (range(1, 13) as $n) {
        careersVacancy($this->tenant, ['title' => "Vacante {$n}", 'slug' => "vacante-{$n}"]);
    }

    $this->get(careersUrl())->assertOk()->assertInertia(fn (Assert $page) => $page->where('vacancies.per_page', 12)->has('vacancies.data', 12)->where('vacancies.total', 13));
});
