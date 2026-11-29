<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Surveys\Actions\CloseApplication;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\RespondentsPage;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\WorkCenter;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/insights-helpers.php';

mutates(RespondentsPage::class);

/*
 * The view by person of an identified application (surveys/respondents): who answered, by name, 25 at a time and searched
 * on the server, each with two key answers and all of them on request. Opening it goes to the audit log, without answers.
 * An anonymous survey has none.
 */

beforeEach(function (): void {
    $this->tenant = surveysCompany();
    workIn($this->tenant);
});

/** @return array<string, mixed> */
function respondentsDefinition(): array
{
    return [
        'sections' => [['key' => 's_general1', 'title' => '', 'visibleWhen' => null, 'questions' => [
            ['key' => 'q_intro001', 'type' => 'info', 'title' => 'Bienvenida', 'required' => false],
            ['key' => 'q_clear001', 'type' => 'yes_no', 'title' => 'Puesto claro', 'required' => true],
            ['key' => 'q_notes001', 'type' => 'long_text', 'title' => 'Qué mejorarías', 'required' => false],
            ['key' => 'q_induct01', 'type' => 'scale', 'title' => 'Inducción', 'required' => true, 'scaleLabels' => ['Nada', 'Mucho']],
            ['key' => 'q_channel1', 'type' => 'single_choice', 'title' => 'Cómo te enteraste', 'required' => false, 'options' => ['Correo', 'Cartel'], 'allowOther' => true],
        ]]],
        'fields' => [],
        'mainQuestionKey' => 'q_induct01',
        'goal' => null,
    ];
}

function respondentsUrl(Survey $survey, Application $application, array $query = []): string
{
    return route('tenant.surveys.applications.respondents', [test()->tenant, $survey, $application->id, ...$query]);
}

/** An identified roster application answered by Carmen, Alejandra and Bruno, of Producción in Planta Apodaca. */
function respondentsApplication(int $people = 3): array
{
    $survey = insightsSurvey(SurveyMode::Identified, respondentsDefinition(), test()->tenant);
    $application = insightsApplication($survey);
    $area = Area::factory()->create(['tenant_id' => test()->tenant->id, 'name' => 'Producción']);
    $center = WorkCenter::factory()->create(['tenant_id' => test()->tenant->id, 'name' => 'Planta Apodaca']);
    foreach (array_slice(['Carmen Ibarra', 'Alejandra Cantú', 'Bruno Garza'], 0, $people) as $i => $name) {
        $employee = Employee::factory()->create(['tenant_id' => test()->tenant->id, 'name' => $name, 'area_id' => $area->id, 'work_center_id' => $center->id]);
        IdentifiedResponse::factory()->create([
            'tenant_id' => test()->tenant->id, 'application_id' => $application->id, 'employee_id' => $employee->id,
            'submitted_at' => '2026-11-2'.($i + 1).' 18:00:00',
            'answers' => ['q_clear001' => 'yes', 'q_induct01' => 5 - $i, 'q_notes001' => "Texto de {$name}", 'q_channel1' => '__other__', 'q_channel1.other' => 'Por mi jefe'],
        ]);
    }

    return [$survey, $application];
}

it('lists who answered by name, with two key answers and every answer written out', function (): void {
    [$survey, $application] = respondentsApplication();

    $this->actingAs(ownerOf($this->tenant))->get(respondentsUrl($survey, $application))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('surveys/respondents')
            ->where('survey', ['id' => $survey->id, 'name' => $survey->name])
            ->where('application.id', $application->id)
            ->where('application.entry', 'roster')
            ->where('answered', 3)
            ->where('keyQuestions', ['q_induct01', 'q_clear001'])
            ->where('filters', ['q' => '', 'show' => 'answered'])
            ->where('tabs', ['answered' => 3, 'pending' => 0])
            ->where('respondents.total', 3)
            ->where('respondents.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === ['Alejandra Cantú', 'Bruno Garza', 'Carmen Ibarra'])
            ->where('respondents.data.0.where', 'Producción · Planta Apodaca')
            ->where('respondents.data.0.submittedOn', '22 de noviembre')
            ->where('respondents.data.0.answers', [
                ['key' => 'q_clear001', 'title' => 'Puesto claro', 'value' => 'Sí'],
                ['key' => 'q_notes001', 'title' => 'Qué mejorarías', 'value' => 'Texto de Alejandra Cantú'],
                ['key' => 'q_induct01', 'title' => 'Inducción', 'value' => '4 de 5'],
                ['key' => 'q_channel1', 'title' => 'Cómo te enteraste', 'value' => 'Otra: Por mi jefe'],
            ]));
});

it('searches by name on the server', function (): void {
    [$survey, $application] = respondentsApplication();

    $this->actingAs(ownerOf($this->tenant))->get(respondentsUrl($survey, $application, ['q' => 'bru']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.q', 'bru')
            ->where('respondents.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === ['Bruno Garza']));
});

it('lists by the name written those who answered by open link, and searches it', function (): void {
    $survey = insightsSurvey(SurveyMode::Identified, respondentsDefinition(), $this->tenant);
    $application = insightsApplication($survey);
    $application->update(['entry' => 'open_link']);
    foreach (['Zoe Ruiz', 'Ana López'] as $name) {
        IdentifiedResponse::factory()->named($name)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'answers' => ['q_induct01' => 3]]);
    }
    $owner = ownerOf($this->tenant);

    $this->actingAs($owner)->get(respondentsUrl($survey, $application))
        ->assertInertia(fn (Assert $page) => $page
            ->where('respondents.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === ['Ana López', 'Zoe Ruiz'])
            ->where('respondents.data.0.where', null));
    $this->actingAs($owner)->get(respondentsUrl($survey, $application, ['q' => 'lopez']))
        ->assertInertia(fn (Assert $page) => $page->where('respondents.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === ['Ana López']));
});

it('writes to the audit log each time it is opened, with no answer', function (): void {
    [$survey, $application] = respondentsApplication();

    $this->actingAs($owner = ownerOf($this->tenant))->get(respondentsUrl($survey, $application))->assertOk();

    $entry = AuditEntry::query()->where('event', 'surveys.respondents_viewed')->sole();
    expect($entry->subject_id)->toBe($application->id)
        ->and($entry->actor_id)->toBe($owner->id)
        ->and($entry->metadata)->toBe(['survey_id' => $survey->id])
        ->and(json_encode($entry->toArray()))->not->toContain('Texto de')->not->toContain('Carmen');
});

it('answers 404 on an anonymous survey, to whoever does not see the survey and to another company', function (): void {
    $anonymous = insightsSurvey(tenant: $this->tenant);
    $closed = insightsApplication($anonymous);
    [$survey, $application] = respondentsApplication();

    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(respondentsUrl($survey, $application))->assertNotFound();
    $owner = ownerOf($this->tenant);
    $this->actingAs($owner)->get(respondentsUrl($anonymous, $closed))->assertNotFound();
    $b = surveysCompany();
    $alien = insightsSurvey(SurveyMode::Identified, respondentsDefinition(), $b);
    $alienApplication = insightsApplication($alien);
    workIn($this->tenant);
    $this->actingAs($owner)->get(route('tenant.surveys.applications.respondents', [$this->tenant, $alien, $alienApplication->id]))->assertNotFound();
    expect(AuditEntry::query()->where('event', 'surveys.respondents_viewed')->count())->toBe(0);
});

it('reads the same number of queries with one person as with three', function (int $people): void {
    [$survey, $application] = respondentsApplication($people);
    $owner = ownerOf($this->tenant);

    $this->expectsDatabaseQueryCount(RESPONDENTS_QUERIES);
    $this->actingAs($owner)->get(respondentsUrl($survey, $application))->assertOk();
})->with([1, 3]);

const RESPONDENTS_QUERIES = 30;

/** Diego and Elena were invited and have not answered; Fernando's invitation was cancelled. */
function respondentsPending(Application $application): void
{
    foreach (['Diego Salinas' => false, 'Elena Treviño' => false, 'Fernando Lozano' => true] as $name => $cancelled) {
        $employee = Employee::factory()->create(['tenant_id' => test()->tenant->id, 'name' => $name]);
        Invitation::factory()->create(['tenant_id' => test()->tenant->id, 'application_id' => $application->id, 'employee_id' => $employee->id, 'cancelled' => $cancelled]);
    }
}

describe('who has not answered', function (): void {
    it('lists by name who was invited and has not answered, never a cancelled invitation, with the count of each tab', function (): void {
        [$survey, $application] = respondentsApplication();
        respondentsPending($application);
        $owner = ownerOf($this->tenant);

        $this->actingAs($owner)->get(respondentsUrl($survey, $application, ['show' => 'pending']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('surveys/respondents')
                ->where('filters', ['q' => '', 'show' => 'pending'])
                ->where('tabs', ['answered' => 3, 'pending' => 2])
                ->where('respondents.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === ['Diego Salinas', 'Elena Treviño'])
                ->where('respondents.data.0.submittedOn', null)
                ->where('respondents.data.0.answers', []));
        $this->actingAs($owner)->get(respondentsUrl($survey, $application, ['show' => 'pending', 'q' => 'elena']))
            ->assertInertia(fn (Assert $page) => $page->where('respondents.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === ['Elena Treviño']));

        expect(AuditEntry::query()->where('event', 'surveys.respondents_viewed')->count())->toBe(2);
    });

    it('still lists who the close cancelled, never who was cancelled before it', function (): void {
        [$survey, $application] = respondentsApplication();
        $application->update(['status' => 'open']);
        respondentsPending($application);
        resolve(CloseApplication::class)->handle($application);

        $this->actingAs(ownerOf($this->tenant))->get(respondentsUrl($survey, $application, ['show' => 'pending']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tabs', ['answered' => 3, 'pending' => 2])
                ->where('respondents.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === ['Diego Salinas', 'Elena Treviño']));
    });

    it('has no such tab by open link: a 404 there', function (): void {
        $survey = insightsSurvey(SurveyMode::Identified, respondentsDefinition(), $this->tenant);
        $application = insightsApplication($survey);
        $application->update(['entry' => 'open_link']);
        $owner = ownerOf($this->tenant);

        $this->actingAs($owner)->get(respondentsUrl($survey, $application))->assertInertia(fn (Assert $page) => $page->where('tabs', ['answered' => 0, 'pending' => null]));
        $this->actingAs($owner)->get(respondentsUrl($survey, $application, ['show' => 'pending']))->assertNotFound();
    });

    it('answers 404 on an anonymous survey', function (): void {
        $survey = insightsSurvey(tenant: $this->tenant);
        $application = insightsApplication($survey);
        respondentsPending($application);

        $this->actingAs(ownerOf($this->tenant))->get(respondentsUrl($survey, $application, ['show' => 'pending']))->assertNotFound();
    });
});
