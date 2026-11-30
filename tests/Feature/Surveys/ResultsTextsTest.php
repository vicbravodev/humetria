<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\ResultsPage;
use App\Modules\Tenancy\Enums\TenantRole;
use Illuminate\Support\Facades\Log;

require_once __DIR__.'/insights-helpers.php';

mutates(ResultsPage::class);

/*
 * The texts of an open question of an application, read apart from the page (tenant.surveys.applications.texts): only the
 * text, ten at a time, in alphabetical order and never in the one they arrived, and only from the floor of texts.
 */

beforeEach(function (): void {
    $this->tenant = surveysCompany();
    workIn($this->tenant);
});

function textsUrl(Survey $survey, Application $application, array $query = ['question' => 'q_notes001']): string
{
    return route('tenant.surveys.applications.texts', [test()->tenant, $survey, $application->id, ...$query]);
}

/** @param  list<string>  $bodies  in the order they arrive */
function storeTexts(Application $application, array $bodies): void
{
    foreach ($bodies as $body) {
        AnonymousComment::factory()->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'question_key' => 'q_notes001', 'body' => $body]);
    }
}

describe('the texts of an anonymous application', function (): void {
    it('gives only the texts, ten at a time, in alphabetical order whatever their case', function (): void {
        $survey = insightsSurvey(tenant: $this->tenant);
        $application = insightsApplication($survey);
        $bodies = ['zapatos de seguridad', 'Más práctica', 'agua en el aula', 'Baños limpios', 'café', 'Descansos', 'equipo nuevo', 'Faltó material', 'guantes', 'Horario', 'instructor puntual', 'Juegos de rol'];
        storeTexts($application, $bodies);
        $owner = ownerOf($this->tenant);

        $first = $this->actingAs($owner)->getJson(textsUrl($survey, $application))->assertOk();
        expect($first->json('data'))->toBe(array_map(fn (string $body): array => ['body' => $body], ['agua en el aula', 'Baños limpios', 'café', 'Descansos', 'equipo nuevo', 'Faltó material', 'guantes', 'Horario', 'instructor puntual', 'Juegos de rol']))
            ->and($first->json('total'))->toBe(12)
            ->and($first->json('last_page'))->toBe(2)
            ->and($first->json('next_page_url'))->toContain('question=q_notes001');

        $this->actingAs($owner)->getJson(textsUrl($survey, $application, ['question' => 'q_notes001', 'page' => 2]))
            ->assertOk()
            ->assertJsonPath('data', [['body' => 'Más práctica'], ['body' => 'zapatos de seguridad']]);
    });

    it('audits and logs each page of texts read, with the question and no text', function (): void {
        $survey = insightsSurvey(tenant: $this->tenant);
        $application = insightsApplication($survey);
        storeTexts($application, array_map(fn (int $i): string => "Texto {$i}", range(1, 12)));
        Log::spy();

        $this->actingAs($owner = ownerOf($this->tenant))->getJson(textsUrl($survey, $application))->assertOk();
        $this->actingAs($owner)->getJson(textsUrl($survey, $application, ['question' => 'q_clarity1']))->assertNotFound();

        $entry = AuditEntry::query()->where('event', 'surveys.texts_viewed')->sole();
        expect($entry->subject_id)->toBe($application->id)
            ->and($entry->actor_id)->toBe($owner->id)
            ->and($entry->metadata)->toEqual(['survey_id' => $survey->id, 'question' => 'q_notes001']);
        Log::shouldHaveReceived('info')->with('surveys.texts_viewed', ['survey_id' => $survey->id, 'application_id' => $application->id, 'question' => 'q_notes001'])->once();
    });

    it('gives nothing under the floor of texts, nor of an application still open, without reading a text', function (string $state, int $texts): void {
        $survey = insightsSurvey(tenant: $this->tenant);
        $application = insightsApplication($survey, state: $state);
        storeTexts($application, array_map(fn (int $i): string => "Texto {$i}", range(1, $texts)));
        $owner = ownerOf($this->tenant);

        $tables = insightsTablesRead(fn () => $this->actingAs($owner)->getJson(textsUrl($survey, $application))->assertNotFound());

        expect($state === 'open' ? $tables : [])->not->toContain('survey_comments', 'survey_responses');
    })->with([
        'nine texts, one under ten' => ['closed', 9],
        'open, with twelve' => ['open', 12],
    ]);

    it('takes the minimum per group when it is above the floor of texts', function (): void {
        $survey = insightsSurvey(tenant: $this->tenant);
        $application = insightsApplication($survey, minGroup: 12);
        storeTexts($application, array_map(fn (int $i): string => "Texto {$i}", range(1, 11)));

        $this->actingAs(ownerOf($this->tenant))->getJson(textsUrl($survey, $application))->assertNotFound();
    });

    it('answers 404 to a question that is not an open one of its version, or to none', function (array $query): void {
        $survey = insightsSurvey(tenant: $this->tenant);
        $application = insightsApplication($survey);
        storeTexts($application, array_map(fn (int $i): string => "Texto {$i}", range(1, 12)));

        $this->actingAs(ownerOf($this->tenant))->getJson(textsUrl($survey, $application, $query))->assertNotFound();
    })->with([
        'a scale' => [['question' => 'q_clarity1']],
        'one the version lacks' => [['question' => 'q_missing1']],
        'none' => [[]],
    ]);
});

it('reads the texts of an identified application from its answers, in alphabetical order, live', function (): void {
    $survey = insightsSurvey(SurveyMode::Identified, tenant: $this->tenant);
    $application = insightsApplication($survey, state: 'open');
    foreach (['Más práctica', 'agua', 'Baños'] as $body) {
        IdentifiedResponse::factory()->named()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'answers' => ['q_clarity1' => 4, 'q_notes001' => $body]]);
    }
    IdentifiedResponse::factory()->named()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'answers' => ['q_clarity1' => 4]]);
    $owner = ownerOf($this->tenant);

    $tables = insightsTablesRead(fn () => $this->actingAs($owner)->getJson(textsUrl($survey, $application))
        ->assertOk()
        ->assertJsonPath('data', [['body' => 'agua'], ['body' => 'Baños'], ['body' => 'Más práctica']]));

    expect($tables)->not->toContain('survey_comments', 'survey_responses');
});

it('answers 404 to whoever does not see the survey', function (): void {
    $survey = insightsSurvey(tenant: $this->tenant);
    $application = insightsApplication($survey);
    storeTexts($application, array_map(fn (int $i): string => "Texto {$i}", range(1, 12)));

    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->getJson(textsUrl($survey, $application))->assertNotFound();
});
