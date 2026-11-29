<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\CutAttribute;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Enums\TenureBand;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\Results\QuestionResult;
use App\Modules\Surveys\Support\Results\ResultsBuilder;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Organization\AreaFactory;
use Database\Factories\Tenancy\WorkCenterFactory;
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

it('cuts by area one at a time: hides the small group and the next smallest with it, never saying how many', function (): void {
    $application = resultsApplication();
    [$large, $medium, $small] = AreaFactory::new()->count(3)->create(['tenant_id' => $application->tenant_id]);
    resultsAnswer($application, 10, ['q_lab00001' => 'yes', 'q_nps00001' => 9, 'q_labok001' => 5], ['area_id' => $large->id]);
    resultsAnswer($application, 6, ['q_lab00001' => 'no', 'q_nps00001' => 2], ['area_id' => $medium->id]);
    resultsAnswer($application, 3, ['q_lab00001' => 'no', 'q_nps00001' => 2], ['area_id' => $small->id]);
    resultsComment($application, 12);

    $results = resultsByKey(ResultsBuilder::forApplication($application, CutAttribute::Area));
    $lab = $results['q_lab00001'];

    expect($lab->base)->toBe(19)
        ->and(array_keys($lab->groups ?? []))->toBe([$large->id])
        ->and($lab->hasHiddenGroups)->toBeTrue()
        ->and($lab->groups[$large->id]->base)->toBe(10)
        ->and($lab->groups[$large->id]->options)->toBe([['label' => 'Sí', 'count' => 10, 'pct' => 100], ['label' => 'No', 'count' => 0, 'pct' => 0]])
        ->and($lab->groups[$large->id]->groups)->toBeNull()
        ->and($results['q_notes001']->textCount)->toBe(12)
        ->and($results['q_notes001']->groups)->toBeNull();
});

it('cuts each question by the people who answered it, after the skips', function (): void {
    $application = resultsApplication();
    [$first, $second] = AreaFactory::new()->count(2)->create(['tenant_id' => $application->tenant_id]);
    resultsAnswer($application, 6, ['q_lab00001' => 'yes', 'q_nps00001' => 9, 'q_labok001' => 5], ['area_id' => $first->id]);
    resultsAnswer($application, 3, ['q_lab00001' => 'yes', 'q_nps00001' => 9, 'q_labok001' => 4], ['area_id' => $second->id]);
    resultsAnswer($application, 6, ['q_lab00001' => 'no', 'q_nps00001' => 9], ['area_id' => $second->id]);

    $results = resultsByKey(ResultsBuilder::forApplication($application, CutAttribute::Area));

    expect(array_keys($results['q_lab00001']->groups ?? []))->toBe([$second->id, $first->id])
        ->and($results['q_lab00001']->hasHiddenGroups)->toBeFalse()
        ->and($results['q_labok001']->base)->toBe(9)
        ->and($results['q_labok001']->groups)->toBe([])
        ->and($results['q_labok001']->hasHiddenGroups)->toBeTrue();
});

it('counts the answers with no group, as by open link, in the suppression without ever showing them', function (): void {
    $application = resultsApplication();
    $center = WorkCenterFactory::new()->create(['tenant_id' => $application->tenant_id]);
    resultsAnswer($application, 8, ['q_lab00001' => 'no', 'q_nps00001' => 9], ['work_center_id' => $center->id]);
    resultsAnswer($application, 2, ['q_lab00001' => 'no', 'q_nps00001' => 9]);

    $lab = resultsByKey(ResultsBuilder::forApplication($application, CutAttribute::WorkCenter))['q_lab00001'];

    expect($lab->groups)->toBe([])
        ->and($lab->hasHiddenGroups)->toBeTrue();
});

it('cuts by tenure band', function (): void {
    $application = resultsApplication();
    resultsAnswer($application, 5, ['q_lab00001' => 'no', 'q_nps00001' => 9], ['tenure_band' => TenureBand::UnderOne->value]);
    resultsAnswer($application, 5, ['q_lab00001' => 'yes', 'q_nps00001' => 9, 'q_labok001' => 3], ['tenure_band' => TenureBand::SixPlus->value]);

    $lab = resultsByKey(ResultsBuilder::forApplication($application, CutAttribute::TenureBand))['q_lab00001'];

    expect(array_keys($lab->groups ?? []))->toBe(['6plus', 'lt1']);
});

it('gives no groups without a cut, nor to a cut of an identified application', function (): void {
    $anonymous = resultsApplication();
    resultsAnswer($anonymous, 5, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
    $uncut = ResultsBuilder::forApplication($anonymous)[0];
    $identified = resultsApplication(SurveyMode::Identified, 'open');
    IdentifiedResponse::factory()->named()->create(['tenant_id' => $identified->tenant_id, 'application_id' => $identified->id, 'answers' => ['q_lab00001' => 'yes', 'q_nps00001' => 10]]);

    expect($uncut->base)->toBe(5)
        ->and($uncut->groups)->toBeNull()
        ->and(ResultsBuilder::forApplication($identified, CutAttribute::Area)[0]->groups)->toBeNull();
});
