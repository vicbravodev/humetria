<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\Results\QuestionResult;
use App\Modules\Surveys\Support\Results\ResultsBuilder;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;

mutates(ResultsBuilder::class);

/**
 * A course evaluation: a yes/no that opens a section about the lab, a recommendation and an open text, with an info block.
 *
 * @return array<string, mixed>
 */
function resultsDefinition(): array
{
    return ['fields' => [], 'sections' => [
        ['key' => 's_general1', 'title' => '', 'visibleWhen' => null, 'questions' => [
            ['key' => 'q_welcome1', 'type' => 'info', 'title' => 'Gracias por venir', 'required' => false],
            ['key' => 'q_lab00001', 'type' => 'yes_no', 'title' => '¿Usó el laboratorio?', 'required' => true],
            ['key' => 'q_nps00001', 'type' => 'recommend', 'title' => '¿Lo recomendaría?', 'required' => true],
            ['key' => 'q_notes001', 'type' => 'long_text', 'title' => 'Comentarios', 'required' => false],
        ]],
        ['key' => 's_lab00001', 'title' => 'Laboratorio', 'visibleWhen' => ['questionKey' => 'q_lab00001', 'equals' => 'yes'], 'questions' => [
            ['key' => 'q_labok001', 'type' => 'scale', 'title' => '¿El equipo funcionó?', 'required' => true, 'scaleLabels' => ['Nada', 'Mucho']],
        ]],
    ]];
}

/** An application of a survey of the current company with that definition, closed unless said, with its frozen minimum. */
function resultsApplication(SurveyMode $mode = SurveyMode::Anonymous, string $state = 'closed', int $minGroup = 5): Application
{
    $tenant = Tenant::factory()->create();
    workIn($tenant);
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'mode' => $mode]);
    $version = SurveyVersion::factory()->frozen()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => resultsDefinition()]);

    $factory = $state === 'draft' ? Application::factory() : Application::factory()->{$state}();

    return $factory->create(['tenant_id' => $tenant->id, 'version_id' => $version->id, 'min_group' => $minGroup]);
}

/** @param  array<string, mixed>  $answers */
function resultsAnswer(Application $application, int $times, array $answers, array $group = []): void
{
    AnonymousResponse::factory()->count($times)->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'answers' => $answers, ...$group]);
}

function resultsComment(Application $application, int $times, string $key = 'q_notes001'): void
{
    foreach (range(1, $times) as $index) {
        AnonymousComment::factory()->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'question_key' => $key, 'body' => "Comentario {$index}"]);
    }
}

/**
 * @param  list<QuestionResult>  $results
 * @return array<string, QuestionResult>
 */
function resultsByKey(array $results): array
{
    return array_column(array_map(fn (QuestionResult $result): array => ['key' => $result->key, 'result' => $result], $results), 'result', 'key');
}

/**
 * The tables the queries of `$read` touched.
 *
 * @return list<string>
 */
function resultsTablesRead(Closure $read): array
{
    $tables = [];
    DB::listen(function ($query) use (&$tables): void {
        preg_match_all('/(?:from|join)\s+"?(survey_[a-z_]+)"?/i', $query->sql, $matches);
        array_push($tables, ...$matches[1]);
    });
    $read();

    return array_values(array_unique($tables));
}

it('shows nothing with 4 answers under a minimum of 5, and every question with 5', function (): void {
    $application = resultsApplication();
    resultsAnswer($application, 4, ['q_lab00001' => 'no', 'q_nps00001' => 9]);

    $four = resultsByKey(ResultsBuilder::forApplication($application));
    resultsAnswer($application, 1, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
    $five = resultsByKey(ResultsBuilder::forApplication($application));

    expect($four['q_lab00001']->hidden)->toBeTrue()
        ->and($four['q_nps00001']->hidden)->toBeTrue()
        ->and($five['q_lab00001']->base)->toBe(5)
        ->and($five['q_nps00001']->base)->toBe(5);
});

it('follows the minimum the application froze, not the company’s now', function (): void {
    $application = resultsApplication(minGroup: 8);
    resultsAnswer($application, 7, ['q_lab00001' => 'no', 'q_nps00001' => 9]);

    expect(resultsByKey(ResultsBuilder::forApplication($application))['q_lab00001']->hidden)->toBeTrue();
});

it('gives the questions in order, without the info blocks', function (): void {
    $application = resultsApplication();

    expect(array_map(fn (QuestionResult $result): string => $result->key, ResultsBuilder::forApplication($application)))
        ->toBe(['q_lab00001', 'q_nps00001', 'q_notes001', 'q_labok001']);
});

it('hides a section that 3 of 20 saw, while the rest of the survey is shown', function (): void {
    $application = resultsApplication();
    resultsAnswer($application, 17, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
    resultsAnswer($application, 3, ['q_lab00001' => 'yes', 'q_nps00001' => 9, 'q_labok001' => 5]);

    $results = resultsByKey(ResultsBuilder::forApplication($application));

    expect($results['q_labok001']->hidden)->toBeTrue()
        ->and($results['q_labok001']->base)->toBeNull()
        ->and($results['q_lab00001']->base)->toBe(20);
});

it('counts the texts of the application apart from the responses: hidden with 9, shown with 10', function (): void {
    $application = resultsApplication();
    resultsAnswer($application, 12, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
    resultsComment($application, 9);

    $nine = resultsByKey(ResultsBuilder::forApplication($application))['q_notes001'];
    resultsComment($application, 1);
    $ten = resultsByKey(ResultsBuilder::forApplication($application))['q_notes001'];

    expect($nine->hidden)->toBeTrue()
        ->and($nine->textCount)->toBeNull()
        ->and($ten->textCount)->toBe(10);
});

it('has no results while an anonymous application is open, and reads none of its answers', function (string $state): void {
    $application = resultsApplication(state: $state);
    resultsAnswer($application, 12, ['q_lab00001' => 'no', 'q_nps00001' => 9]);

    $results = null;
    $tables = resultsTablesRead(function () use ($application, &$results): void {
        $results = ResultsBuilder::forApplication($application);
    });

    expect($results)->toBe([])
        ->and($tables)->not->toContain('survey_responses')
        ->and($tables)->not->toContain('survey_comments')
        ->and($tables)->not->toContain('survey_identified_responses');
})->with(['open', 'scheduled']);

it('never reads the identified answers for an anonymous application', function (): void {
    $application = resultsApplication();
    resultsAnswer($application, 12, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
    resultsComment($application, 10);

    $tables = resultsTablesRead(fn () => ResultsBuilder::forApplication($application));

    expect($tables)->toContain('survey_responses')
        ->and($tables)->toContain('survey_comments')
        ->and($tables)->not->toContain('survey_identified_responses');
});

it('reads an identified application live, with no minimum, and its texts from its answers', function (): void {
    $application = resultsApplication(SurveyMode::Identified, 'open');
    IdentifiedResponse::factory()->named()->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'answers' => ['q_lab00001' => 'yes', 'q_nps00001' => 10, 'q_notes001' => 'Muy claro', 'q_labok001' => 4]]);
    IdentifiedResponse::factory()->named('Luis Mora')->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'answers' => ['q_lab00001' => 'no', 'q_nps00001' => 3]]);

    $results = [];
    $tables = resultsTablesRead(function () use ($application, &$results): void {
        $results = resultsByKey(ResultsBuilder::forApplication($application));
    });

    expect($results['q_lab00001']->base)->toBe(2)
        ->and($results['q_nps00001']->recommend)->toBe(['score' => 0, 'promoters' => 50, 'passives' => 0, 'detractors' => 50])
        ->and($results['q_notes001']->textCount)->toBe(1)
        ->and($results['q_labok001']->base)->toBe(1)
        ->and($tables)->not->toContain('survey_responses')
        ->and($tables)->not->toContain('survey_comments');
});

it('has nothing for an application still in draft, identified or not', function (SurveyMode $mode): void {
    expect(ResultsBuilder::forApplication(resultsApplication($mode, 'draft')))->toBe([]);
})->with([SurveyMode::Identified, SurveyMode::Anonymous]);
