<?php

declare(strict_types=1);

use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\ExpectationFailedException;

require_once __DIR__.'/insights-helpers.php';

/*
 * No page RH sees of an anonymous survey carries one person's answers: every GET of the panel of Encuestas is walked with
 * twelve responses and twelve texts stored, and its props hold no response, no text and no map of answers.
 */

/**
 * Fails when `$props` carry the id of a stored response or text, a text, or a map named answers.
 *
 * @param  array<array-key, mixed>  $props
 */
function expectNoSurveyResponses(array $props): void
{
    $json = json_encode($props, JSON_THROW_ON_ERROR);
    foreach (AnonymousResponse::query()->withoutGlobalScopes()->pluck('id') as $id) {
        expect($json)->not->toContain($id);
    }
    foreach (AnonymousComment::query()->withoutGlobalScopes()->get(['id', 'body']) as $comment) {
        expect($json)->not->toContain($comment->id)->not->toContain($comment->body);
    }
    expect($json)->not->toContain('"answers"');
}

beforeEach(function (): void {
    $this->tenant = surveysCompany();
    workIn($this->tenant);
});

it('fails when a prop carries a stored response, a text or a map of answers', function (): void {
    $survey = insightsSurvey(tenant: $this->tenant);
    $application = insightsApplication($survey);
    insightsAnswer($application, 1, ['q_clarity1' => 4]);
    $comment = AnonymousComment::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'question_key' => 'q_notes001', 'body' => 'Falta material']);
    $id = AnonymousResponse::query()->sole()->id;

    expect(fn () => expectNoSurveyResponses(['rows' => [['ref' => $id]]]))->toThrow(ExpectationFailedException::class)
        ->and(fn () => expectNoSurveyResponses(['c' => $comment->id]))->toThrow(ExpectationFailedException::class)
        ->and(fn () => expectNoSurveyResponses(['quote' => 'Falta material']))->toThrow(ExpectationFailedException::class)
        ->and(fn () => expectNoSurveyResponses(['answers' => ['q_clarity1' => 4]]))->toThrow(ExpectationFailedException::class);
});

it('keeps every response and text of an anonymous survey out of the props of every page of the panel', function (): void {
    $survey = insightsSurvey(definition: insightsDefinition([null, 50]), tenant: $this->tenant);
    $application = insightsApplication($survey, fields: ['f_teacher1' => 'Laura Pérez']);
    insightsResponses($application, 6, 2, 4);
    foreach (range(1, 12) as $i) {
        AnonymousComment::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'question_key' => 'q_notes001', 'body' => "Comentario secreto {$i}"]);
    }
    $this->actingAs(ownerOf($this->tenant));
    $visited = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $name = $route->getName();
        if ($name === null || ! str_starts_with($name, 'tenant.surveys.') || ! in_array('GET', $route->methods(), true) || $name === 'tenant.surveys.applications.qr') {
            continue;
        }

        $response = $this->get(route($name, [
            'tenant' => $this->tenant, 'survey' => $survey, 'application' => $application->id,
            'version' => $application->version_id, 'field' => 'f_teacher1', 'value' => 'Laura Pérez', 'question' => 'q_notes001',
        ]));
        $visited[] = $name;
        if ($name === 'tenant.surveys.applications.respondents') {
            // The view by person is only of an identified survey: an anonymous one has none.
            $response->assertNotFound();

            continue;
        }
        if ($name === 'tenant.surveys.applications.edit') {
            // Only a draft is edited: a launched application has no form.
            $response->assertNotFound();

            continue;
        }
        $response->assertOk();

        if ($name === 'tenant.surveys.applications.texts') {
            // The one route that gives texts by design (from ten, in alphabetical order): the text alone, no id, no answer.
            expect(collect($response->json('data'))->map(fn (array $text): array => array_keys($text))->unique()->all())->toBe([['body']]);
            foreach (AnonymousResponse::query()->pluck('id') as $id) {
                expect((string) $response->getContent())->not->toContain($id);
            }
        } elseif (str_ends_with($name, '.export')) {
            // A CSV: counts by question and option, never a text nor an id.
            $csv = (string) $response->streamedContent();
            expect($csv)->not->toContain('Comentario secreto');
            foreach (AnonymousResponse::query()->pluck('id') as $id) {
                expect($csv)->not->toContain($id);
            }
        } elseif ($response->headers->get('X-Inertia') !== null || str_contains((string) $response->getContent(), 'data-page')) {
            $response->assertInertia(fn (Assert $page) => expectNoSurveyResponses($page->toArray()['props']));
        }
    }

    expect($visited)->toContain('tenant.surveys.index', 'tenant.surveys.show', 'tenant.surveys.builder', 'tenant.surveys.applications.results', 'tenant.surveys.applications.texts', 'tenant.surveys.results', 'tenant.surveys.fields.values', 'tenant.surveys.applications.respondents', 'tenant.surveys.applications.show', 'tenant.surveys.applications.create', 'tenant.surveys.audience', 'tenant.surveys.applications.edit', 'tenant.surveys.applications.export', 'tenant.surveys.export');
});
