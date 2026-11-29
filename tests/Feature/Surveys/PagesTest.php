<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Surveys\Http\Requests\ListSurveysRequest;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyShare;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Inertia\Testing\AssertableInertia as Assert;

mutates(ListSurveysRequest::class);

/*
 * The pages of Encuestas: the list, the detail of a survey and its builder. Each shows only the surveys the person may see
 * (SurveyAccess), with counts and states, never an answer.
 */

/** A survey of `$tenant` made by `$creator` (an hr member when none), with its version 1. */
function pageSurvey(Tenant $tenant, ?User $creator = null, array $attributes = [], array $version = []): Survey
{
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => ($creator ?? memberOf($tenant, TenantRole::Hr))->id, ...$attributes]);
    SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, ...$version]);

    return $survey;
}

beforeEach(function (): void {
    $this->tenant = surveysCompany();
    workIn($this->tenant);
});

describe('the list of surveys', function (): void {
    it('lists the surveys the person sees, with their counts and who made them', function (): void {
        $hr = memberOf($this->tenant, TenantRole::Hr);
        $mine = pageSurvey($this->tenant, $hr, ['name' => 'Satisfacción de capacitación']);
        SurveyShare::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $mine->id, 'user_id' => memberOf($this->tenant, TenantRole::Viewer)->id]);
        $version = $mine->versions()->sole();
        Application::factory()->open()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $mine->id, 'version_id' => $version->id]);
        Application::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $mine->id, 'version_id' => $version->id]);
        $colleague = memberOf($this->tenant, TenantRole::Hr);
        $shared = pageSurvey($this->tenant, $colleague, ['name' => 'Comedor 2026']);
        SurveyShare::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $shared->id, 'user_id' => $hr->id]);
        pageSurvey($this->tenant, null, ['name' => 'De otra persona']);

        $this->actingAs($hr)->get(route('tenant.surveys.index', $this->tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('surveys/index')
                ->where('surveys.total', 2)
                ->where('tabs', ['all' => 2, 'mine' => 1, 'shared' => 1])
                ->where('filters', ['q' => '', 'tab' => 'all'])
                ->where('can.manage', true)
                ->where('minGroup', 5)
                ->has('surveys.data', 2)
                ->where('surveys.data', fn ($rows): bool => collect($rows)->pluck('name')->sort()->values()->all() === ['Comedor 2026', 'Satisfacción de capacitación'])
                ->has('templates', 6));
    });

    it('describes each row by its counts, its version and its creator', function (): void {
        $hr = memberOf($this->tenant, TenantRole::Hr);
        $hr->update(['name' => 'Laura Garza']);
        $survey = pageSurvey($this->tenant, $hr, ['name' => 'Capacitación'], ['frozen_at' => now()]);
        $survey->versions()->create(['tenant_id' => $this->tenant->id, 'number' => 2, 'definition' => ['sections' => [], 'fields' => []]]);
        $first = $survey->versions()->where('number', 1)->sole();
        Application::factory()->open()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'version_id' => $first->id]);
        Application::factory()->scheduled()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'version_id' => $first->id]);
        SurveyShare::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'user_id' => memberOf($this->tenant, TenantRole::Viewer)->id]);

        $this->actingAs($hr)->get(route('tenant.surveys.index', $this->tenant))
            ->assertInertia(fn (Assert $page) => $page
                ->where('surveys.data.0.id', $survey->id)
                ->where('surveys.data.0.mode', 'anonymous')
                ->where('surveys.data.0.version', 2)
                ->where('surveys.data.0.versionId', $survey->versions()->where('number', 2)->value('id'))
                ->where('surveys.data.0.draft', true)
                ->where('surveys.data.0.applications', 2)
                ->where('surveys.data.0.open', 1)
                ->where('surveys.data.0.scheduled', 1)
                ->where('surveys.data.0.owner', 'Laura Garza')
                ->where('surveys.data.0.mine', true)
                ->where('surveys.data.0.sharedWithMe', false)
                ->where('surveys.data.0.shares', 1)
                ->where('surveys.data.0.manageable', true)
                ->where('surveys.data.0.lastActivity', fn ($day): bool => is_string($day) && $day !== ''));
    });

    it('filters by tab and search on the server', function (string $tab, ?string $search, array $names): void {
        $hr = memberOf($this->tenant, TenantRole::Hr);
        pageSurvey($this->tenant, $hr, ['name' => 'Satisfacción de capacitación']);
        pageSurvey($this->tenant, $hr, ['name' => 'Transporte de personal']);
        $shared = pageSurvey($this->tenant, null, ['name' => 'Comedor de capacitación']);
        SurveyShare::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $shared->id, 'user_id' => $hr->id]);

        $this->actingAs($hr)->get(route('tenant.surveys.index', [$this->tenant, 'tab' => $tab, 'q' => $search]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('surveys.data', fn ($rows): bool => collect($rows)->pluck('name')->sort()->values()->all() === $names)
                ->where('filters.tab', $tab));
    })->with([
        'mine' => ['mine', null, ['Satisfacción de capacitación', 'Transporte de personal']],
        'shared with me' => ['shared', null, ['Comedor de capacitación']],
        'a search' => ['all', 'capacitacion', ['Comedor de capacitación', 'Satisfacción de capacitación']],
        'another search' => ['all', 'transporte', ['Transporte de personal']],
    ]);

    it('reads an unknown tab as all', function (): void {
        pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr));

        $this->actingAs($hr)->get(route('tenant.surveys.index', [$this->tenant, 'tab' => 'other']))
            ->assertInertia(fn (Assert $page) => $page->where('filters.tab', 'all')->where('surveys.total', 1));
    });

    it('marks as manageable only what the person may manage', function (): void {
        $viewer = memberWith($this->tenant, TenantRole::Viewer, ['view-all-surveys']);
        pageSurvey($this->tenant);

        $this->actingAs($viewer)->get(route('tenant.surveys.index', $this->tenant))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.manage', false)
                ->where('surveys.data.0.manageable', false)
                ->where('surveys.data.0.mine', false)
                ->where('surveys.data.0.sharedWithMe', false));
    });

    it('lets the owner manage every survey', function (): void {
        pageSurvey($this->tenant);

        $this->actingAs(ownerOf($this->tenant))->get(route('tenant.surveys.index', $this->tenant))
            ->assertInertia(fn (Assert $page) => $page->where('surveys.data.0.manageable', true));
    });

    it('shows the applications open now of the surveys the person sees, the next to close first and four at most', function (): void {
        $this->travelTo(Carbon\CarbonImmutable::parse('2026-12-04 12:00', 'America/Mexico_City'));
        $hr = memberOf($this->tenant, TenantRole::Hr);
        $survey = pageSurvey($this->tenant, $hr, ['name' => 'Capacitación']);
        $version = $survey->versions()->sole();
        $make = fn (array $attributes, string $state = 'open') => Application::factory()->{$state}()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'version_id' => $version->id, ...$attributes]);
        $link = $make(['name' => 'Montacargas', 'entry' => 'open_link', 'closes_on' => '2026-12-05']);
        AnonymousResponse::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'application_id' => $link->id]);
        $roster = $make(['name' => 'Inducción', 'closes_on' => '2026-12-06']);
        App\Modules\Surveys\Models\Invitation::factory()->answered()->create(['tenant_id' => $this->tenant->id, 'application_id' => $roster->id]);
        App\Modules\Surveys\Models\Invitation::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'application_id' => $roster->id]);
        foreach (range(1, 3) as $i) {
            $make(['name' => "Más tarde {$i}", 'closes_on' => '2026-12-2'.$i]);
        }
        $make(['name' => 'Cerrada'], 'closed');
        // Its last day ended in Mexico: the hourly close has not reached it yet, but it takes no answers.
        $make(['name' => 'Ya venció', 'closes_on' => '2026-12-03']);
        $hidden = pageSurvey($this->tenant, null, ['name' => 'Ajena']);
        Application::factory()->open()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $hidden->id, 'version_id' => $hidden->versions()->sole()->id, 'name' => 'De otra encuesta', 'closes_on' => '2026-12-04']);

        $this->actingAs($hr)->get(route('tenant.surveys.index', $this->tenant))
            ->assertInertia(fn (Assert $page) => $page
                ->where('openNow', fn ($cards): bool => collect($cards)->pluck('name')->all() === ['Montacargas', 'Inducción', 'Más tarde 1', 'Más tarde 2'])
                ->where('openNow.0', ['id' => $link->id, 'surveyId' => $survey->id, 'name' => 'Montacargas', 'survey' => 'Capacitación', 'mode' => 'anonymous', 'entry' => 'open_link', 'answered' => 2, 'invited' => null, 'closesText' => 'sábado 5 de diciembre'])
                ->where('openNow.1.answered', 1)
                ->where('openNow.1.invited', 3));
    });

    it('reads the list in the same queries for one survey or for many', function (int $surveys): void {
        $hr = memberOf($this->tenant, TenantRole::Hr);
        foreach (range(1, $surveys) as $i) {
            $survey = pageSurvey($this->tenant, $hr);
            Application::factory()->open()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'version_id' => $survey->versions()->sole()->id]);
        }
        $this->actingAs($hr);
        $this->get(route('tenant.surveys.index', $this->tenant));

        // Two more for «Abiertas ahora»: its applications and their surveys.
        $this->expectsDatabaseQueryCount(29);
        $this->get(route('tenant.surveys.index', $this->tenant))->assertOk();
    })->with([1, 8]);

    it('sends no answer and nothing of the surveys the person cannot see', function (): void {
        $hr = memberOf($this->tenant, TenantRole::Hr);
        $hidden = pageSurvey($this->tenant, null, ['name' => 'Encuesta secreta']);
        $application = Application::factory()->closed()->openLink()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $hidden->id, 'version_id' => $hidden->versions()->sole()->id]);
        AnonymousResponse::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'answers' => ['q_secret01' => 'Respuesta íntima']]);

        $props = json_encode($this->actingAs($hr)->get(route('tenant.surveys.index', $this->tenant))->viewData('page'), JSON_THROW_ON_ERROR);

        expect($props)->not->toContain('Encuesta secreta')
            ->not->toContain($hidden->id)
            ->not->toContain('Respuesta íntima');
    });

    it('answers 404 without the module and 403 without view-surveys', function (): void {
        $this->actingAs(ownerOf($without = Tenant::factory()->create()))->get(route('tenant.surveys.index', $without))->assertNotFound();
        $this->actingAs(memberHolding($this->tenant, ['handle-complaints']))->get(route('tenant.surveys.index', $this->tenant))->assertForbidden();
    });
});

describe('the detail of a survey', function (): void {
    it('shows its versions, its applications and who sees it', function (): void {
        $hr = memberOf($this->tenant, TenantRole::Hr);
        $hr->update(['name' => 'Laura Garza']);
        $survey = pageSurvey($this->tenant, $hr, ['name' => 'Capacitación'], ['frozen_at' => now(), 'definition' => validSurveyDefinition()]);
        $first = $survey->versions()->sole();
        $survey->versions()->create(['tenant_id' => $this->tenant->id, 'number' => 2, 'definition' => validSurveyDefinition()]);
        $field = $first->definition['fields'][0]['key'];
        $open = Application::factory()->open()->openLink()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'version_id' => $first->id, 'name' => 'Seguridad en almacén', 'field_values' => [$field => 'Laura Pérez'], 'opens_on' => '2026-12-03', 'closes_on' => '2026-12-05']);
        AnonymousResponse::factory()->count(3)->create(['tenant_id' => $this->tenant->id, 'application_id' => $open->id]);
        Application::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'version_id' => $first->id]);
        $viewer = memberOf($this->tenant, TenantRole::Viewer);
        $viewer->update(['name' => 'Ana Villarreal']);
        SurveyShare::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'user_id' => $viewer->id]);

        $this->actingAs($hr)->get(route('tenant.surveys.show', [$this->tenant, $survey->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('surveys/show')
                ->where('survey.id', $survey->id)
                ->where('survey.name', 'Capacitación')
                ->where('survey.mode', 'anonymous')
                ->where('survey.fields', collect($first->definition['fields'])->pluck('label')->all())
                ->where('versions.0.number', 2)
                ->where('versions.0.frozen', false)
                ->where('versions.1.number', 1)
                ->where('versions.1.frozen', true)
                ->where('versions.1.applications', 2)
                ->where('versions.1.questions', fn ($count): bool => $count > 0)
                ->where('applicationTabs', ['open' => 1, 'scheduled' => 0, 'closed' => 1, 'all' => 2])
                ->where('filters.status', 'all')
                ->where('applications.total', 2)
                ->where('applications.data', fn ($rows): bool => collect($rows)->firstWhere('name', 'Seguridad en almacén') === [
                    'id' => $open->id,
                    'name' => 'Seguridad en almacén',
                    'status' => 'open',
                    'entry' => 'open_link',
                    'dates' => '3 al 5 de diciembre',
                    'fields' => $first->definition['fields'][0]['label'].': Laura Pérez',
                    'answered' => 3,
                    'invited' => null,
                ])
                ->where('people', [
                    ['id' => $hr->id, 'name' => 'Laura Garza', 'creator' => true, 'manages' => true],
                    ['id' => $viewer->id, 'name' => 'Ana Villarreal', 'creator' => false, 'manages' => false],
                ])
                ->where('can.manage', true));
    });

    it('filters the applications by their state', function (): void {
        $hr = memberOf($this->tenant, TenantRole::Hr);
        $survey = pageSurvey($this->tenant, $hr);
        $version = $survey->versions()->sole();
        Application::factory()->open()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'version_id' => $version->id, 'name' => 'Abierta']);
        Application::factory()->scheduled()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'version_id' => $version->id, 'name' => 'Programada']);

        $this->actingAs($hr)->get(route('tenant.surveys.show', [$this->tenant, $survey->id, 'status' => 'scheduled']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', 'scheduled')
                ->where('applications.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === ['Programada']));
    });

    it('counts who answered against who was invited in an application by roster', function (): void {
        $survey = pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr));
        $application = Application::factory()->open()->roster()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'version_id' => $survey->versions()->sole()->id]);
        App\Modules\Surveys\Models\Invitation::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'answered' => true]);
        App\Modules\Surveys\Models\Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        App\Modules\Surveys\Models\Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'cancelled' => true]);

        $this->actingAs($hr)->get(route('tenant.surveys.show', [$this->tenant, $survey->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('applications.data.0.answered', 2)
                ->where('applications.data.0.invited', 3));
    });

    it('still counts as invited who the close cancelled, never who was cancelled before it', function (): void {
        $survey = pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr));
        $application = Application::factory()->open()->roster()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'version_id' => $survey->versions()->sole()->id]);
        App\Modules\Surveys\Models\Invitation::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'answered' => true]);
        App\Modules\Surveys\Models\Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        App\Modules\Surveys\Models\Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'cancelled' => true]);
        resolve(App\Modules\Surveys\Actions\CloseApplication::class)->handle($application);

        $this->actingAs($hr)->get(route('tenant.surveys.show', [$this->tenant, $survey->id, 'status' => 'closed']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('applications.data.0.answered', 2)
                ->where('applications.data.0.invited', 3));
    });

    it('answers 404 for a survey the person cannot see or of another company', function (): void {
        $alien = pageSurvey($this->tenant);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(route('tenant.surveys.show', [$this->tenant, $alien->id]))->assertNotFound();

        $other = surveysCompany();
        workIn($other);
        $theirs = pageSurvey($other);
        $this->actingAs(ownerOf($this->tenant))->get(route('tenant.surveys.show', [$this->tenant, $theirs->id]))->assertNotFound();
    });

    it('lets see but not manage whoever only has view-all-surveys', function (): void {
        $survey = pageSurvey($this->tenant);

        $this->actingAs(memberWith($this->tenant, TenantRole::Hr, ['view-all-surveys']))->get(route('tenant.surveys.show', [$this->tenant, $survey->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.manage', false));
    });

    it('reads the detail in the same queries for one application or for many', function (int $applications): void {
        $survey = pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr));
        Application::factory()->count($applications)->open()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'version_id' => $survey->versions()->sole()->id]);
        $this->actingAs($hr);
        $this->get(route('tenant.surveys.show', [$this->tenant, $survey->id]));

        $this->expectsDatabaseQueryCount(33);
        $this->get(route('tenant.surveys.show', [$this->tenant, $survey->id]))->assertOk();
    })->with([1, 8]);

    it('sends no answer of its applications', function (): void {
        $survey = pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr));
        $application = Application::factory()->closed()->openLink()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'version_id' => $survey->versions()->sole()->id]);
        AnonymousResponse::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'answers' => ['q_secret01' => 'Respuesta íntima']]);

        $props = json_encode($this->actingAs($hr)->get(route('tenant.surveys.show', [$this->tenant, $survey->id]))->viewData('page'), JSON_THROW_ON_ERROR);

        expect($props)->not->toContain('Respuesta íntima')->not->toContain('q_secret01');
    });
});

describe('whom a survey can be shared with', function (): void {
    it('offers the members who can view surveys, but not its creator nor whoever has it already', function (): void {
        $owner = ownerOf($this->tenant);
        $hr = memberOf($this->tenant, TenantRole::Hr);
        $survey = pageSurvey($this->tenant, $hr);
        $diana = memberOf($this->tenant, TenantRole::Viewer);
        $diana->update(['name' => 'Diana Ramírez']);
        $shared = memberOf($this->tenant, TenantRole::Viewer);
        SurveyShare::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'user_id' => $shared->id]);

        $options = $this->actingAs($hr)->getJson(route('tenant.surveys.shares.options', [$this->tenant, $survey->id]))->assertOk()->json();

        expect(collect($options)->pluck('value')->sort()->values()->all())->toBe(collect([(string) $diana->id, (string) $owner->id])->sort()->values()->all())
            ->and(collect($options)->firstWhere('value', (string) $diana->id))->toBe(['value' => (string) $diana->id, 'label' => 'Diana Ramírez']);
    });

    it('finds them by what was typed', function (): void {
        $survey = pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr));
        memberOf($this->tenant, TenantRole::Viewer)->update(['name' => 'Diana Ramírez']);
        memberOf($this->tenant, TenantRole::Viewer)->update(['name' => 'Rodolfo Cantú']);

        $options = $this->actingAs($hr)->getJson(route('tenant.surveys.shares.options', [$this->tenant, $survey->id, 'q' => 'ramirez']))->json();

        expect(collect($options)->pluck('label')->all())->toBe(['Diana Ramírez']);
    });

    it('answers 404 for a survey the person cannot see and 403 for one they do not manage', function (): void {
        $alien = pageSurvey($this->tenant);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->getJson(route('tenant.surveys.shares.options', [$this->tenant, $alien->id]))->assertNotFound();
        $this->actingAs(memberWith($this->tenant, TenantRole::Viewer, ['view-all-surveys']))->getJson(route('tenant.surveys.shares.options', [$this->tenant, $alien->id]))->assertForbidden();
    });
});

describe('the builder of a version', function (): void {
    it('opens a version with its definition, the types its mode allows and whether it is the latest', function (): void {
        $survey = pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr), ['name' => 'Capacitación'], ['definition' => validSurveyDefinition()]);
        $version = $survey->versions()->sole();

        $this->actingAs($hr)->get(route('tenant.surveys.builder', [$this->tenant, $survey->id, $version->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('surveys/builder')
                ->where('survey', ['id' => $survey->id, 'name' => 'Capacitación', 'mode' => 'anonymous', 'modeLocked' => false])
                ->where('version.id', $version->id)
                ->where('version.number', 1)
                ->where('version.frozen', false)
                ->where('version.frozenOn', null)
                ->where('version.latest', true)
                ->where('version.definition', validSurveyDefinition())
                ->where('allowedTypes', ['single_choice', 'multiple_choice', 'scale', 'matrix', 'recommend', 'short_text', 'long_text', 'yes_no', 'info'])
                ->where('can.manage', true));
    });

    it('opens a definition saved before its newer keys, and a blank draft, with their defaults written out', function (): void {
        $legacy = validSurveyDefinition();
        unset($legacy['mainQuestionKey'], $legacy['goal'], $legacy['fields'][0]['required']);
        $survey = pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr), [], ['definition' => $legacy]);
        $blank = pageSurvey($this->tenant, $hr);

        $this->actingAs($hr)->get(route('tenant.surveys.builder', [$this->tenant, $survey->id, $survey->versions()->sole()->id]))
            ->assertInertia(fn (Assert $page) => $page->where('version.definition', validSurveyDefinition()));
        $this->actingAs($hr)->get(route('tenant.surveys.builder', [$this->tenant, $blank->id, $blank->versions()->sole()->id]))
            ->assertInertia(fn (Assert $page) => $page->where('version.definition', ['sections' => [], 'fields' => [], 'mainQuestionKey' => null, 'goal' => null]));
    });

    it('allows number and date in an identified survey', function (): void {
        $survey = pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr), ['mode' => 'identified']);

        $this->actingAs($hr)->get(route('tenant.surveys.builder', [$this->tenant, $survey->id, $survey->versions()->sole()->id]))
            ->assertInertia(fn (Assert $page) => $page->where('allowedTypes', fn ($types): bool => in_array('number', collect($types)->all(), true) && in_array('date', collect($types)->all(), true)));
    });

    it('opens a frozen version, older than the latest, to read', function (): void {
        $survey = pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr), [], ['frozen_at' => now()]);
        $first = $survey->versions()->sole();
        $survey->versions()->create(['tenant_id' => $this->tenant->id, 'number' => 2, 'definition' => ['sections' => [], 'fields' => []]]);

        $this->actingAs($hr)->get(route('tenant.surveys.builder', [$this->tenant, $survey->id, $first->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('version.frozen', true)
                ->where('version.frozenOn', fn ($day): bool => is_string($day) && $day !== '')
                ->where('version.latest', false));
    });

    it('lets read but not manage whoever only has view-all-surveys', function (): void {
        $survey = pageSurvey($this->tenant);

        $this->actingAs(memberWith($this->tenant, TenantRole::Hr, ['view-all-surveys']))->get(route('tenant.surveys.builder', [$this->tenant, $survey->id, $survey->versions()->sole()->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.manage', false));
    });

    it('answers 404 for a survey the person cannot see and for a version of another survey', function (): void {
        $hr = memberOf($this->tenant, TenantRole::Hr);
        $alien = pageSurvey($this->tenant);
        $this->actingAs($hr)->get(route('tenant.surveys.builder', [$this->tenant, $alien->id, $alien->versions()->sole()->id]))->assertNotFound();

        $mine = pageSurvey($this->tenant, $hr);
        $this->actingAs($hr)->get(route('tenant.surveys.builder', [$this->tenant, $mine->id, $alien->versions()->sole()->id]))->assertNotFound();
    });
});

describe('where each change leads', function (): void {
    it('takes a new survey to its builder', function (array $body): void {
        $hr = memberOf($this->tenant, TenantRole::Hr);

        $response = $this->actingAs($hr)->postJson(route('tenant.surveys.store', $this->tenant), $body);

        $survey = Survey::query()->sole();
        $response->assertRedirect(route('tenant.surveys.builder', [$this->tenant, $survey->id, $survey->versions()->sole()->id]));
    })->with([
        'blank' => [['name' => 'Comedor', 'mode' => 'anonymous']],
        'from a template' => [['name' => 'Capacitación', 'mode' => 'anonymous', 'template' => 'training']],
    ]);

    it('takes a duplicate to its builder', function (): void {
        $source = pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr));

        $response = $this->actingAs($hr)->postJson(route('tenant.surveys.duplicate', [$this->tenant, $source->id]), ['name' => 'Copia', 'mode' => 'anonymous']);

        $copy = Survey::query()->whereKeyNot($source->id)->sole();
        $response->assertRedirect(route('tenant.surveys.builder', [$this->tenant, $copy->id, $copy->versions()->sole()->id]));
    });

    it('keeps a saved draft in its builder', function (): void {
        $survey = pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr));
        $version = $survey->versions()->sole();

        $this->actingAs($hr)->putJson(route('tenant.surveys.builder.save', [$this->tenant, $survey->id, $version->id]), ['definition' => validSurveyDefinition()])
            ->assertRedirect(route('tenant.surveys.builder', [$this->tenant, $survey->id, $version->id]));
    });

    it('takes a new version to its builder', function (): void {
        $survey = pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr), [], ['frozen_at' => now(), 'definition' => validSurveyDefinition()]);

        $response = $this->actingAs($hr)->postJson(route('tenant.surveys.versions.store', [$this->tenant, $survey->id]));

        $response->assertRedirect(route('tenant.surveys.builder', [$this->tenant, $survey->id, $survey->versions()->where('number', 2)->sole()->id]));
    });

    it('keeps the tab of applications the detail was on', function (): void {
        $survey = pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr));
        $viewer = memberOf($this->tenant, TenantRole::Viewer);
        $closed = route('tenant.surveys.show', [$this->tenant, $survey->id, 'status' => 'closed']);
        $this->actingAs($hr);

        $this->postJson(route('tenant.surveys.shares.store', [$this->tenant, $survey->id, 'status' => 'closed']), ['user_id' => $viewer->id])->assertRedirect($closed);
        $this->deleteJson(route('tenant.surveys.shares.destroy', [$this->tenant, $survey->id, $viewer->id, 'status' => 'closed']))->assertRedirect($closed);
        $this->putJson(route('tenant.surveys.mode', [$this->tenant, $survey->id, 'status' => 'closed']), ['mode' => 'identified'])->assertRedirect($closed);
        // A tab that does not exist is the default one.
        $this->putJson(route('tenant.surveys.mode', [$this->tenant, $survey->id, 'status' => 'other']), ['mode' => 'anonymous'])
            ->assertRedirect(route('tenant.surveys.show', [$this->tenant, $survey->id]));
    });

    it('keeps a change of mode and of sharing in the detail of the survey', function (): void {
        $survey = pageSurvey($this->tenant, $hr = memberOf($this->tenant, TenantRole::Hr));
        $viewer = memberOf($this->tenant, TenantRole::Viewer);
        $detail = route('tenant.surveys.show', [$this->tenant, $survey->id]);
        $this->actingAs($hr);

        $this->putJson(route('tenant.surveys.mode', [$this->tenant, $survey->id]), ['mode' => 'identified'])->assertRedirect($detail);
        $this->postJson(route('tenant.surveys.shares.store', [$this->tenant, $survey->id]), ['user_id' => $viewer->id])->assertRedirect($detail);
        $this->deleteJson(route('tenant.surveys.shares.destroy', [$this->tenant, $survey->id, $viewer->id]))->assertRedirect($detail);
    });
});
