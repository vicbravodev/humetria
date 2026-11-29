<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Models\Area;
use App\Modules\Surveys\Actions\CloseApplication;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\ResultsPage;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/insights-helpers.php';

mutates(ResultsPage::class);

/*
 * The results of an application of a survey (surveys/results): what its questions say, the summary, the findings and the
 * priority matrix, through the same minimums as the reading layer. An anonymous application shows nothing until it closes,
 * without reading a single response; an identified one is read live.
 */

beforeEach(function (): void {
    $this->tenant = surveysCompany();
    workIn($this->tenant);
});

/** A closed anonymous course evaluation of the company with thirty responses that move with the recommendation. */
function resultsPageSurvey(SurveyMode $mode = SurveyMode::Anonymous): Survey
{
    return insightsSurvey($mode, insightsDefinition([null, 50]), test()->tenant);
}

function resultsUrl(Survey $survey, string $application, array $query = []): string
{
    return route('tenant.surveys.applications.results', [test()->tenant, $survey, $application, ...$query]);
}

describe('the results of an application', function (): void {
    it('shows a closed anonymous application: its summary, findings, matrix and every question', function (): void {
        $survey = resultsPageSurvey();
        $application = insightsApplication($survey, fields: ['f_teacher1' => 'Laura Pérez']);
        insightsResponses($application);
        Invitation::factory()->count(40)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        Invitation::factory()->cancelled()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        AnonymousComment::factory()->count(12)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'question_key' => 'q_notes001']);

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('surveys/results')
                ->where('survey', ['id' => $survey->id, 'name' => $survey->name, 'mode' => 'anonymous'])
                ->where('scope.kind', 'application')
                ->where('scope.application.id', $application->id)
                ->where('scope.application.status', 'closed')
                ->where('scope.application.entry', 'roster')
                ->where('scope.application.fields', [['key' => 'f_teacher1', 'label' => 'Instructor', 'value' => 'Laura Pérez']])
                ->where('available', true)
                ->where('minGroup', 5)
                ->where('minGroupWarning', false)
                ->where('floors', ['recommend' => 30, 'comments' => 10])
                ->where('cuts', true)
                ->where('cut', null)
                ->where('summary.participation', ['answered' => 30, 'expected' => 40])
                ->where('summary.main', ['title' => '¿Lo recomendaría?', 'type' => 'recommend', 'value' => 0, 'goal' => 50, 'status' => 'below', 'delta' => null])
                ->where('summary.favorable.delta', null)
                ->where('summary.comments', ['count' => 12, 'floor' => 10])
                ->where('previous', null)
                ->has('questions', 5)
                ->where('questions.0.key', 'q_nps00001')
                ->where('questions.0.recommend.score', 0)
                ->where('questions.4.textCount', 12)
                ->where('questions.4.groups', null)
                ->where('matrix.points', fn ($points): bool => collect($points)->pluck('label')->contains('Explicó con claridad'))
                ->where('findings', fn ($findings): bool => collect($findings)->contains(fn (array $finding): bool => $finding['type'] === 'distinguishes' && $finding['subject'] === 'Explicó con claridad' && $finding['index'] === false))
                ->where('can.respondents', false));
    });

    it('names a matrix row as the subject of what it says', function (): void {
        $survey = resultsPageSurvey();
        $application = insightsApplication($survey);
        insightsResponses($application);

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id))
            ->assertInertia(fn (Assert $page) => $page
                ->where('matrix.points', fn ($points): bool => collect($points)->pluck('label')->contains('Resolvió las dudas')));
    });

    it('compares with the application before: the change of the index and of the favorable share', function (): void {
        $survey = resultsPageSurvey();
        $before = insightsApplication($survey, daysAgo: 30);
        $before->update(['name' => 'Primeros auxilios · 17 oct']);
        insightsResponses($before, 6, 6, 18);
        $application = insightsApplication($survey);
        insightsResponses($application, 18, 6, 6);

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id))
            ->assertInertia(fn (Assert $page) => $page
                ->where('previous', 'Primeros auxilios · 17 oct')
                ->where('summary.main.value', 40)
                ->where('summary.main.delta', 80)
                ->where('summary.favorable.delta', fn ($delta): bool => is_int($delta) && $delta > 0)
                ->where('findings', fn ($findings): bool => collect($findings)->contains(fn (array $finding): bool => $finding['type'] === 'change' && $finding['index'] === true && $finding['numbers']['from'] === -40)));
    });

    it('shows nothing of an anonymous application until it closes, without reading a response or a text', function (string $state): void {
        $survey = resultsPageSurvey();
        $application = insightsApplication($survey, state: $state);
        insightsResponses($application);

        $tables = insightsTablesRead(fn () => $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('surveys/results')
                ->where('available', false)
                ->where('summary', null)
                ->where('findings', [])
                ->where('matrix', null)
                ->where('questions', [])));

        expect($tables)->not->toContain('survey_responses', 'survey_comments', 'survey_identified_responses');
    })->with(['open', 'scheduled']);

    it('never reads the identified responses on an anonymous page, nor the anonymous ones on an identified page', function (): void {
        $anonymous = resultsPageSurvey();
        $closed = insightsApplication($anonymous);
        insightsResponses($closed);
        $identified = resultsPageSurvey(SurveyMode::Identified);
        $live = insightsApplication($identified, state: 'open');
        insightsResponses($live, 3, 1, 1);
        $owner = ownerOf($this->tenant);

        expect(insightsTablesRead(fn () => $this->actingAs($owner)->get(resultsUrl($anonymous, $closed->id))->assertOk()))->not->toContain('survey_identified_responses')
            ->and(insightsTablesRead(fn () => $this->actingAs($owner)->get(resultsUrl($identified, $live->id))->assertOk()))->not->toContain('survey_responses', 'survey_comments');
    });

    it('reads an identified application live, offers the view by person and never a cut', function (): void {
        $survey = resultsPageSurvey(SurveyMode::Identified);
        $application = insightsApplication($survey, state: 'open');
        insightsResponses($application, 2, 1, 1);

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id, ['cut' => 'area']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('available', true)
                ->where('cuts', false)
                ->where('cut', null)
                ->where('minGroupWarning', false)
                ->where('summary.participation.answered', 4)
                ->where('questions.1.favorable', 75)
                ->where('can.respondents', true));
    });

    it('warns with no minimum per group, and promises nothing', function (): void {
        $survey = resultsPageSurvey();
        $application = insightsApplication($survey, minGroup: 1);
        insightsResponses($application, 2, 1, 1);

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id))
            ->assertInertia(fn (Assert $page) => $page->where('minGroup', 1)->where('minGroupWarning', true));
    });

    it('offers the builder of the latest version to whoever manages the survey, and to no one else', function (): void {
        $survey = resultsPageSurvey();
        $application = insightsApplication($survey);
        $viewer = memberWith($this->tenant, TenantRole::Viewer, ['view-all-surveys']);
        $survey->update(['owner_user_id' => ($creator = memberOf($this->tenant, TenantRole::Hr))->id]);

        $this->actingAs($creator)->get(resultsUrl($survey, $application->id))
            ->assertInertia(fn (Assert $page) => $page->where('can.manage', true)->where('builderVersionId', $survey->versions()->value('id')));
        $this->actingAs($viewer)->get(resultsUrl($survey, $application->id))
            ->assertInertia(fn (Assert $page) => $page->where('can.manage', false)->where('builderVersionId', null));
    });

    it('reads the same number of queries with 12 responses as with 60', function (int $times): void {
        $survey = resultsPageSurvey();
        $application = insightsApplication($survey);
        insightsResponses($application, $times, $times, $times);
        AnonymousComment::factory()->count(12)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'question_key' => 'q_notes001']);
        $owner = ownerOf($this->tenant);

        $this->expectsDatabaseQueryCount(RESULTS_QUERIES);
        $this->actingAs($owner)->get(resultsUrl($survey, $application->id))->assertOk();
    })->with([4, 20]);
});

const RESULTS_QUERIES = 66; // with the audit entry of the view

/**
 * A closed anonymous application cut by area: Producción (12) rates clarity 5, Almacén (10) 2, and Mantenimiento (8) and
 * Calidad (3) follow, the second under the minimum and the first hidden with it so it cannot be worked out.
 *
 * @return array{Survey, App\Modules\Surveys\Models\Application}
 */
function resultsByArea(string $entry = 'roster'): array
{
    $survey = resultsPageSurvey();
    $application = insightsApplication($survey);
    $application->update(['entry' => $entry]);
    foreach ([['Producción', 12, 5], ['Almacén', 10, 2], ['Mantenimiento', 8, 4], ['Calidad', 3, 4]] as [$name, $times, $clarity]) {
        $area = Area::factory()->create(['tenant_id' => test()->tenant->id, 'name' => $name]);
        insightsAnswer($application, $times, ['q_nps00001' => 8, 'q_clarity1' => $clarity, 'q_useful01' => 4], ['area_id' => $area->id]);
        Invitation::factory()->count($times)->create(['tenant_id' => test()->tenant->id, 'application_id' => $application->id, 'area_id' => $area->id, 'answered' => true]);
    }

    return [$survey, $application];
}

/**
 * A course whose section «Más» opens only for who answered yes to the gate, and an optional scale. Producción (12) and
 * Almacén (10) answer yes and everything; Duo (2) and Trio (3) yes, skipping the optional one; the one person of Solo answers
 * no, so never sees «Más», and skips the optional one too; Compras was invited and nobody of it answered.
 *
 * @return array{Survey, App\Modules\Surveys\Models\Application}
 */
function resultsGatedByArea(): array
{
    $definition = ['fields' => [], 'mainQuestionKey' => null, 'goal' => null, 'sections' => [
        ['key' => 's_general1', 'title' => '', 'visibleWhen' => null, 'questions' => [
            ['key' => 'q_gate0001', 'type' => 'yes_no', 'title' => '¿Usó el equipo?', 'required' => true],
            ['key' => 'q_opt00001', 'type' => 'scale', 'title' => 'Opcional', 'required' => false, 'scaleLabels' => ['Nada', 'Mucho']],
        ]],
        ['key' => 's_more0001', 'title' => 'Más', 'visibleWhen' => ['questionKey' => 'q_gate0001', 'equals' => 'yes'], 'questions' => [
            ['key' => 'q_more0001', 'type' => 'scale', 'title' => '¿Funcionó?', 'required' => true, 'scaleLabels' => ['Nada', 'Mucho']],
        ]],
    ]];
    $survey = insightsSurvey(SurveyMode::Anonymous, $definition, test()->tenant);
    $application = insightsApplication($survey);
    foreach ([['Producción', 12, true, true], ['Almacén', 10, true, true], ['Duo', 2, true, false], ['Trio', 3, true, false], ['Solo', 1, false, false], ['Compras', 0, true, true]] as [$name, $times, $yes, $optional]) {
        $area = Area::factory()->create(['tenant_id' => test()->tenant->id, 'name' => $name]);
        $answers = $yes ? ['q_gate0001' => 'yes', 'q_more0001' => 4] : ['q_gate0001' => 'no'];
        insightsAnswer($application, $times, $optional ? [...$answers, 'q_opt00001' => 5] : $answers, ['area_id' => $area->id]);
        Invitation::factory()->count(max(2, $times))->create(['tenant_id' => test()->tenant->id, 'application_id' => $application->id, 'area_id' => $area->id, 'answered' => $times > 0]);
    }
    // One person with no area answers no to the gate and skips the optional one.
    insightsAnswer($application, 1, ['q_gate0001' => 'no']);
    Invitation::factory()->create(['tenant_id' => test()->tenant->id, 'application_id' => $application->id, 'area_id' => null, 'answered' => true]);

    return [$survey, $application];
}

describe('one cut at a time', function (): void {
    it('shows the groups of a question that may be shown, by name, and names the protected ones without a figure', function (): void {
        [$survey, $application] = resultsByArea();

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id, ['cut' => 'area']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('cut', 'area')
                ->where('questions.1.groups', fn ($groups): bool => collect($groups)->pluck('name')->all() === ['Producción', 'Almacén'])
                ->where('questions.1.groups.0.result.favorable', 100)
                ->where('questions.1.groups.1.result.favorable', 0)
                ->where('questions.1.hasHiddenGroups', true)
                ->where('findings', fn ($findings): bool => collect($findings)->contains(fn (array $finding): bool => $finding['type'] === 'gap'
                    && $finding['numbers']['highGroup'] === 'Producción' && $finding['numbers']['lowGroup'] === 'Almacén'))
                ->where('questions.1.hiddenGroups', fn ($hidden): bool => collect($hidden)->pluck('name')->sort()->values()->all() === ['Calidad', 'Mantenimiento']
                    && collect($hidden)->every(fn (array $group): bool => array_keys($group) === ['id', 'name'])));
    });

    it('names the same protected groups on every question, whatever each person answered or skipped', function (): void {
        [$survey, $application] = resultsGatedByArea();

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id, ['cut' => 'area']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('questions', function ($questions): bool {
                    $named = collect($questions)->map(fn (array $question): array => collect($question['hiddenGroups'])->pluck('name')->sort()->values()->all());
                    $shown = collect($questions)->map(fn (array $question): array => collect($question['groups'])->pluck('name')->sort()->values()->all());

                    return $named->unique()->values()->all() === [['Compras', 'Duo', 'Solo', 'Trio']]
                        && $shown->unique()->values()->all() === [['Almacén', 'Producción']]
                        && collect($questions)->pluck('restHidden')->unique()->values()->all() === [true]
                        && collect($questions)->pluck('hasHiddenGroups')->unique()->values()->all() === [true];
                }));
    });

    it('names no group whose invitations were all cancelled', function (): void {
        [$survey, $application] = resultsGatedByArea();
        $gone = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Baja']);
        Invitation::factory()->cancelled()->count(2)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'area_id' => $gone->id]);

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id, ['cut' => 'area']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('questions', fn ($questions): bool => collect($questions)->every(fn (array $question): bool => collect($question['hiddenGroups'])->pluck('name')->sort()->values()->all() === ['Compras', 'Duo', 'Solo', 'Trio'])));
    });

    it('never names the answers without a group: it says only that other groups are protected', function (): void {
        [$survey, $application] = resultsByArea();
        insightsAnswer($application, 2, ['q_nps00001' => 8, 'q_clarity1' => 4]);
        Invitation::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'area_id' => null, 'answered' => true]);

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id, ['cut' => 'area']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('questions.1.restHidden', true)
                ->where('questions.1.hiddenGroups', fn ($hidden): bool => collect($hidden)->every(fn (array $group): bool => is_string($group['id']) && $group['id'] !== '__rest'))
                ->where('questions.0.restHidden', true));
    });

    it('never cuts the texts, nor an application by open link', function (): void {
        [$survey, $application] = resultsByArea('open_link');

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id, ['cut' => 'area']))
            ->assertInertia(fn (Assert $page) => $page->where('cuts', false)->where('cut', null)->where('questions.1.groups', null));
    });

    it('names the bands of seniority', function (): void {
        $survey = resultsPageSurvey();
        $application = insightsApplication($survey);
        insightsAnswer($application, 6, ['q_clarity1' => 5], ['tenure_band' => '1to3']);
        insightsAnswer($application, 6, ['q_clarity1' => 4], ['tenure_band' => '6plus']);

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id, ['cut' => 'tenure_band']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('questions.1.groups', fn ($groups): bool => collect($groups)->pluck('name')->sort()->values()->all() === ['6 años o más', 'De 1 a 3 años']));
    });
    it('names the work centers', function (): void {
        $survey = resultsPageSurvey();
        $application = insightsApplication($survey);
        foreach (['Planta Norte' => 5, 'Tienda Centro' => 4] as $name => $clarity) {
            $center = WorkCenter::factory()->create(['tenant_id' => $this->tenant->id, 'name' => $name]);
            insightsAnswer($application, 6, ['q_clarity1' => $clarity], ['work_center_id' => $center->id]);
        }

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id, ['cut' => 'work_center']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('cut', 'work_center')
                ->where('questions.1.groups', fn ($groups): bool => collect($groups)->pluck('name')->sort()->values()->all() === ['Planta Norte', 'Tienda Centro']));
    });
});

describe('what viewing the results leaves behind', function (): void {
    it('audits and logs each view of an application with results, with its cut and no answer', function (): void {
        [$survey, $application] = resultsByArea();
        Log::spy();

        $this->actingAs($owner = ownerOf($this->tenant))->get(resultsUrl($survey, $application->id, ['cut' => 'area']))->assertOk();

        $entry = AuditEntry::query()->where('event', 'surveys.results_viewed')->sole();
        expect($entry->subject_id)->toBe($application->id)
            ->and($entry->actor_id)->toBe($owner->id)
            ->and($entry->metadata)->toEqual(['survey_id' => $survey->id, 'scope' => 'application', 'cut' => 'area']);
        Log::shouldHaveReceived('info')->with('surveys.results_viewed', ['survey_id' => $survey->id, 'application_id' => $application->id, 'scope' => 'application', 'cut' => 'area'])->once();
    });

    it('leaves nothing while there is nothing to read', function (): void {
        $survey = resultsPageSurvey();
        $application = insightsApplication($survey, state: 'open');
        insightsResponses($application);

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id))->assertOk();

        expect(AuditEntry::query()->where('event', 'surveys.results_viewed')->count())->toBe(0);
    });
});

describe('after the close cancelled who had not answered', function (): void {
    it('still expects who the close cancelled, never who was cancelled before it', function (): void {
        $survey = resultsPageSurvey();
        $application = insightsApplication($survey, state: 'open');
        insightsResponses($application);
        Invitation::factory()->count(30)->answered()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        Invitation::factory()->count(10)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        Invitation::factory()->cancelled()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        resolve(CloseApplication::class)->handle($application);

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id))
            ->assertInertia(fn (Assert $page) => $page->where('available', true)->where('summary.participation', ['answered' => 30, 'expected' => 40]));
    });

    it('names the protected groups from who was invited, also a group where nobody answered and people with no group', function (): void {
        [$survey, $application] = resultsByArea();
        $application->update(['status' => 'open']);
        $nobody = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Compras']);
        Invitation::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'area_id' => $nobody->id]);
        Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'area_id' => null]);
        resolve(CloseApplication::class)->handle($application);

        $this->actingAs(ownerOf($this->tenant))->get(resultsUrl($survey, $application->id, ['cut' => 'area']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('questions.1.hiddenGroups', fn ($hidden): bool => collect($hidden)->pluck('name')->sort()->values()->all() === ['Calidad', 'Compras', 'Mantenimiento'])
                ->where('questions.1.restHidden', true));
    });
});

describe('who sees the results of an application', function (): void {
    it('answers 404 to whoever does not see the survey, to another company and to an application of another survey', function (): void {
        $survey = resultsPageSurvey();
        $application = insightsApplication($survey);
        $other = resultsPageSurvey();

        $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(resultsUrl($survey, $application->id))->assertNotFound();
        $owner = ownerOf($this->tenant);
        $this->actingAs($owner)->get(resultsUrl($other, $application->id))->assertNotFound();
        $b = surveysCompany();
        $alien = insightsSurvey(SurveyMode::Anonymous, null, $b);
        $alienApplication = insightsApplication($alien);
        workIn($this->tenant);
        $this->actingAs($owner)->get(route('tenant.surveys.applications.results', [$this->tenant, $alien, $alienApplication->id]))->assertNotFound();
    });

    it('answers 403 to a member without view-surveys', function (): void {
        $survey = resultsPageSurvey();
        $application = insightsApplication($survey);

        $this->actingAs(memberHolding($this->tenant, ['view-climate']))->get(resultsUrl($survey, $application->id))->assertForbidden();
    });
});
