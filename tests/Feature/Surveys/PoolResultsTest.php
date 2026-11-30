<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Surveys\Actions\CloseApplication;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyShare;
use App\Modules\Surveys\Support\Results\Scope;
use App\Modules\Surveys\Support\ResultsPage;
use App\Modules\Tenancy\Enums\TenantRole;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/insights-helpers.php';

mutates(ResultsPage::class, Scope::class);

/*
 * The results of a survey summed over the applications with one value of a field (surveys/results with `?field=&value=`):
 * the same reading as an application, plus the main indicator application by application. Only applications with results
 * enter, each question only from those that met their own minimum.
 */

beforeEach(function (): void {
    $this->tenant = surveysCompany();
    workIn($this->tenant);
});

function poolUrl(Survey $survey, array $query = []): string
{
    return route('tenant.surveys.results', [test()->tenant, $survey, ...$query]);
}

/** Two closed courses of Laura Pérez (a worse one first), an open one of hers and a closed one of Ricardo Treviño. */
function poolSurvey(SurveyMode $mode = SurveyMode::Anonymous): Survey
{
    $survey = insightsSurvey($mode, insightsDefinition([null, 50]), test()->tenant);
    $first = insightsApplication($survey, daysAgo: 40, fields: ['f_teacher1' => 'Laura Pérez']);
    $first->update(['name' => 'Seguridad en almacén · 3 oct']);
    insightsResponses($first, 12, 6, 12);
    $last = insightsApplication($survey, daysAgo: 5, fields: ['f_teacher1' => 'Laura Pérez']);
    $last->update(['name' => 'Inducción de seguridad · nov']);
    insightsResponses($last, 18, 6, 6);
    insightsResponses(insightsApplication($survey, state: 'open', fields: ['f_teacher1' => 'Laura Pérez']), 6, 0, 0);
    insightsResponses(insightsApplication($survey, daysAgo: 10, fields: ['f_teacher1' => 'Ricardo Treviño']), 6, 6, 18);

    return $survey;
}

describe('the results summed by a field', function (): void {
    it('sums the applications with results of one value, with the trend of the main indicator and the gap against the other values', function (): void {
        $survey = poolSurvey();

        $this->actingAs(ownerOf($this->tenant))->get(poolUrl($survey, ['field' => 'f_teacher1', 'value' => 'Laura Pérez']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('surveys/results')
                ->where('scope.kind', 'pool')
                ->where('scope.field', ['key' => 'f_teacher1', 'label' => 'Instructor'])
                ->where('scope.value', 'Laura Pérez')
                ->where('scope.fields', [['key' => 'f_teacher1', 'label' => 'Instructor']])
                ->where('scope.applications', fn ($applications): bool => collect($applications)->pluck('name')->all() === ['Seguridad en almacén · 3 oct', 'Inducción de seguridad · nov'])
                ->where('available', true)
                ->where('cuts', false)
                ->where('summary.participation', ['answered' => 60, 'expected' => 0])
                ->where('summary.main.value', 20)
                ->where('questions.0.base', 60)
                ->where('trend.type', 'recommend')
                ->where('trend.goal', 50)
                ->where('trend.points', fn ($points): bool => collect($points)->pluck('value')->all() === [0, 40])
                ->where('findings', fn ($findings): bool => collect($findings)->contains(fn (array $finding): bool => $finding['type'] === 'gap' && $finding['index'] === true
                    && $finding['numbers']['highGroup'] === 'Laura Pérez' && $finding['numbers']['lowGroup'] === 'Ricardo Treviño')));
    });

    it('audits and logs each view of a sum with results, with its field and never the value typed', function (): void {
        $survey = poolSurvey();
        Log::spy();

        $this->actingAs($owner = ownerOf($this->tenant))->get(poolUrl($survey, ['field' => 'f_teacher1', 'value' => 'Laura Pérez']))->assertOk();
        $this->actingAs($owner)->get(poolUrl($survey, ['field' => 'f_teacher1']))->assertOk();

        $entry = AuditEntry::query()->where('event', 'surveys.results_viewed')->sole();
        expect($entry->subject_id)->toBe($survey->id)
            ->and($entry->actor_id)->toBe($owner->id)
            ->and($entry->metadata)->toEqual(['survey_id' => $survey->id, 'scope' => 'pool', 'field' => 'f_teacher1']);
        Log::shouldHaveReceived('info')->with('surveys.results_viewed', ['survey_id' => $survey->id, 'scope' => 'pool', 'field' => 'f_teacher1'])->once();
    });

    it('expects a number only when every application summed expects one', function (): void {
        $survey = insightsSurvey(SurveyMode::Anonymous, insightsDefinition([null, 50]), $this->tenant);
        foreach ([[40, 30], [5, null]] as [$daysAgo, $expected]) {
            $application = insightsApplication($survey, daysAgo: $daysAgo, fields: ['f_teacher1' => 'Laura Pérez']);
            $application->update(['entry' => 'open_link', 'expected_count' => $expected]);
            insightsResponses($application, 4, 1, 1);
        }

        $this->actingAs(ownerOf($this->tenant))->get(poolUrl($survey, ['field' => 'f_teacher1', 'value' => 'Laura Pérez']))
            ->assertInertia(fn (Assert $page) => $page->where('summary.participation', ['answered' => 12, 'expected' => null]));
    });

    it('still expects who each application cancelled when it closed', function (): void {
        $survey = insightsSurvey(SurveyMode::Anonymous, insightsDefinition([null, 50]), $this->tenant);
        foreach ([40, 5] as $daysAgo) {
            $application = insightsApplication($survey, daysAgo: $daysAgo, state: 'open', fields: ['f_teacher1' => 'Laura Pérez']);
            insightsResponses($application, 4, 1, 1);
            Invitation::factory()->count(6)->answered()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
            Invitation::factory()->count(4)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
            resolve(CloseApplication::class)->handle($application);
        }

        $this->actingAs(ownerOf($this->tenant))->get(poolUrl($survey, ['field' => 'f_teacher1', 'value' => 'Laura Pérez']))
            ->assertInertia(fn (Assert $page) => $page->where('summary.participation', ['answered' => 12, 'expected' => 20]));
    });

    it('says of each question how many of the applications summed entered it', function (): void {
        $survey = poolSurvey();
        $small = insightsApplication($survey, daysAgo: 20, fields: ['f_teacher1' => 'Laura Pérez']);
        insightsAnswer($small, 3, ['q_nps00001' => 9, 'q_clarity1' => 4]);
        insightsAnswer($small, 6, ['q_useful01' => 5]);

        $this->actingAs(ownerOf($this->tenant))->get(poolUrl($survey, ['field' => 'f_teacher1', 'value' => 'Laura Pérez']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('questions.0.applications', ['entered' => 2, 'of' => 3])
                ->where('questions.2.applications', ['entered' => 3, 'of' => 3])
                ->where('questions.4.applications', ['entered' => 0, 'of' => 3]));
    });

    it('counts no applications on the results of a single one', function (): void {
        $survey = poolSurvey();
        $application = $survey->applications()->where('name', 'Inducción de seguridad · nov')->sole();

        $this->actingAs(ownerOf($this->tenant))->get(route('tenant.surveys.applications.results', [$this->tenant, $survey, $application->id]))
            ->assertInertia(fn (Assert $page) => $page->where('questions.0.applications', null));
    });

    it('asks for a field and a value before summing anything, without reading a response', function (array $query, ?array $field): void {
        $survey = poolSurvey();

        $tables = insightsTablesRead(fn () => $this->actingAs(ownerOf($this->tenant))->get(poolUrl($survey, $query))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('scope.field', $field)
                ->where('scope.value', null)
                ->where('available', false)
                ->where('questions', [])
                ->where('trend', null)
                ->where('scope.fields', [['key' => 'f_teacher1', 'label' => 'Instructor']])));

        expect($tables)->not->toContain('survey_responses', 'survey_comments', 'survey_identified_responses');
    })->with([
        'nothing' => [[], null],
        'a field without a value' => [['field' => 'f_teacher1'], ['key' => 'f_teacher1', 'label' => 'Instructor']],
        'a field the survey lacks' => [['field' => 'f_missing1', 'value' => 'Laura Pérez'], null],
    ]);

    it('draws no trend of a survey without a main question', function (): void {
        $definition = insightsDefinition();
        $definition['sections'][0]['questions'] = array_values(array_filter($definition['sections'][0]['questions'], fn (array $question): bool => $question['type'] !== 'recommend'));
        $survey = insightsSurvey(SurveyMode::Anonymous, $definition, $this->tenant);
        foreach ([40, 5] as $daysAgo) {
            insightsAnswer(insightsApplication($survey, daysAgo: $daysAgo, fields: ['f_teacher1' => 'Laura Pérez']), 6, ['q_clarity1' => 4]);
        }

        $this->actingAs(ownerOf($this->tenant))->get(poolUrl($survey, ['field' => 'f_teacher1', 'value' => 'Laura Pérez']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('available', true)->where('mainKey', null)->where('trend', null));
    });

    it('shows nothing of a value with no application with results', function (): void {
        $survey = poolSurvey();

        $this->actingAs(ownerOf($this->tenant))->get(poolUrl($survey, ['field' => 'f_teacher1', 'value' => 'Nadie']))
            ->assertInertia(fn (Assert $page) => $page->where('scope.value', 'Nadie')->where('available', false)->where('scope.applications', []));
    });

    it('never reads the identified responses of an anonymous sum', function (): void {
        $survey = poolSurvey();

        expect(insightsTablesRead(fn () => $this->actingAs(ownerOf($this->tenant))->get(poolUrl($survey, ['field' => 'f_teacher1', 'value' => 'Laura Pérez']))->assertOk()))
            ->not->toContain('survey_identified_responses');
    });

    it('reads the same number of queries whatever the responses', function (int $times): void {
        $survey = insightsSurvey(definition: insightsDefinition([null, 50]), tenant: $this->tenant);
        foreach ([40, 5] as $daysAgo) {
            insightsResponses(insightsApplication($survey, daysAgo: $daysAgo, fields: ['f_teacher1' => 'Laura Pérez']), $times, $times, $times);
        }
        $owner = ownerOf($this->tenant);

        $this->expectsDatabaseQueryCount(POOL_QUERIES);
        $this->actingAs($owner)->get(poolUrl($survey, ['field' => 'f_teacher1', 'value' => 'Laura Pérez']))->assertOk();
    })->with([4, 20]);

    it('answers 404 to whoever does not see the survey', function (): void {
        $survey = poolSurvey();

        $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(poolUrl($survey))->assertNotFound();
    });
});

const POOL_QUERIES = 87; // with the audit entry of the view

describe('the values of a field', function (): void {
    it('offers the values a field took, to whoever sees the survey', function (): void {
        $survey = poolSurvey();
        SurveyShare::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'user_id' => ($viewer = memberOf($this->tenant, TenantRole::Viewer))->id]);

        $this->actingAs($viewer)->getJson(route('tenant.surveys.fields.values', [$this->tenant, $survey, 'f_teacher1', 'q' => 'lau']))
            ->assertOk()
            ->assertExactJson([['value' => 'Laura Pérez', 'label' => 'Laura Pérez']]);
        $this->actingAs($viewer)->getJson(route('tenant.surveys.fields.values', [$this->tenant, $survey, 'f_teacher1']))
            ->assertOk()
            ->assertExactJson([['value' => 'Laura Pérez', 'label' => 'Laura Pérez'], ['value' => 'Ricardo Treviño', 'label' => 'Ricardo Treviño']]);
    });

    it('answers 404 to whoever does not see the survey', function (): void {
        $survey = poolSurvey();

        $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->getJson(route('tenant.surveys.fields.values', [$this->tenant, $survey, 'f_teacher1']))->assertNotFound();
    });
});

it('reads the trend of only the applications asked for', function (): void {
    $survey = poolSurvey();
    $ids = $survey->applications()->where('field_values->f_teacher1', 'Laura Pérez')->where('status', 'closed')->pluck('id')->all();

    $points = App\Modules\Surveys\Support\Results\ResultsBuilder::trend($survey, 'q_nps00001', $ids);

    expect(array_column($points, 'applicationId'))->toEqualCanonicalizing($ids)
        ->and(count($points))->toBe(2);
});
