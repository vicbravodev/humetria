<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\CutAttribute;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Enums\TenureBand;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\Results\ApplicationAnswers;
use App\Modules\Surveys\Support\Results\ApplicationPool;
use App\Modules\Surveys\Support\Results\QuestionResult;
use App\Modules\Surveys\Support\Results\ResultsBuilder;
use App\Modules\Surveys\Support\Results\ResultsCsv;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Organization\AreaFactory;
use Database\Factories\Tenancy\WorkCenterFactory;
use Illuminate\Support\Facades\DB;

mutates(ResultsBuilder::class, ApplicationAnswers::class, ApplicationPool::class, CutAttribute::class);

// The applications below close on fixed dates and the factory opens them relative to «now»: «now» is fixed too.
beforeEach(fn () => $this->travelTo('2026-12-01 12:00:00'));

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

it('counts the roster answers with no group (a person with no center) in the suppression without ever showing them', function (): void {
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

/** A closed application of `$version` given by `$teacher`, closed on `$closesOn`, with the minimum of 5. */
function resultsGiven(SurveyVersion $version, string $teacher, string $closesOn = '2027-03-01', string $state = 'closed'): Application
{
    return Application::factory()->{$state}()->create([
        'tenant_id' => $version->tenant_id, 'version_id' => $version->id, 'min_group' => 5,
        'field_values' => ['f_teacher1' => $teacher], 'closes_on' => $closesOn,
    ]);
}

/** A survey of the current company with its first version, frozen, on the course definition. */
function resultsSurvey(SurveyMode $mode = SurveyMode::Anonymous): SurveyVersion
{
    $tenant = Tenant::factory()->create();
    workIn($tenant);
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'mode' => $mode]);

    return SurveyVersion::factory()->frozen()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => resultsDefinition()]);
}

it('sums only the applications where the question stood on its own: subtracting A from A+B never reveals the hidden section of B', function (): void {
    $version = resultsSurvey();
    $a = resultsGiven($version, 'Laura Pérez');
    resultsAnswer($a, 5, ['q_lab00001' => 'yes', 'q_nps00001' => 9, 'q_labok001' => 5]);
    resultsAnswer($a, 5, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
    $b = resultsGiven($version, 'Laura Pérez');
    resultsAnswer($b, 3, ['q_lab00001' => 'yes', 'q_nps00001' => 9, 'q_labok001' => 1]);
    resultsAnswer($b, 7, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
    $survey = $version->survey()->firstOrFail();

    $both = resultsByKey(ResultsBuilder::forPool(ApplicationPool::byField($survey, 'f_teacher1', 'Laura Pérez')));
    $b->update(['field_values' => ['f_teacher1' => 'Otra persona']]);
    $onlyA = resultsByKey(ResultsBuilder::forPool(ApplicationPool::byField($survey, 'f_teacher1', 'Laura Pérez')));

    expect($both['q_lab00001']->base)->toBe(20)
        ->and($both['q_labok001']->base)->toBe(5)
        ->and($both['q_labok001']->options)->toBe($onlyA['q_labok001']->options)
        ->and($onlyA['q_lab00001']->base)->toBe(10);
});

/**
 * The summed texts of a survey whose applications by Laura Pérez have these texts (10 answers each).
 *
 * @param  list<int>  $texts
 */
function resultsPooledTexts(array $texts): QuestionResult
{
    $version = resultsSurvey();
    foreach ($texts as $count) {
        $application = resultsGiven($version, 'Laura Pérez');
        resultsAnswer($application, 10, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
        resultsComment($application, $count);
    }

    return resultsByKey(ResultsBuilder::forPool(ApplicationPool::byField($version->survey()->firstOrFail(), 'f_teacher1', 'Laura Pérez')))['q_notes001'];
}

it('sums the texts of an application only when it has 10 on its own: 5 and 5 make nothing', function (): void {
    $pool = resultsPooledTexts([5, 5]);

    expect($pool->hidden)->toBeTrue()
        ->and($pool->textCount)->toBeNull();
});

it('sums only the application that reached 10 texts: 10 and 6 show 10', function (): void {
    expect(resultsPooledTexts([10, 6])->textCount)->toBe(10);
});

it('never reveals the texts of an application under 10 by subtracting one sum from another', function (): void {
    $version = resultsSurvey();
    $a = resultsGiven($version, 'Laura Pérez');
    resultsAnswer($a, 10, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
    resultsComment($a, 7);
    $b = resultsGiven($version, 'Laura Pérez');
    resultsAnswer($b, 10, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
    resultsComment($b, 12);
    $survey = $version->survey()->firstOrFail();

    $both = resultsByKey(ResultsBuilder::forPool(ApplicationPool::byField($survey, 'f_teacher1', 'Laura Pérez')))['q_notes001'];
    $a->update(['field_values' => ['f_teacher1' => 'Otra persona']]);
    $onlyB = resultsByKey(ResultsBuilder::forPool(ApplicationPool::byField($survey, 'f_teacher1', 'Laura Pérez')))['q_notes001'];

    expect($both->textCount)->toBe(12)
        ->and($both->textCount)->toBe($onlyB->textCount);
});

it('leaves out of the sum the applications still open and those of another value', function (): void {
    $version = resultsSurvey();
    resultsAnswer(resultsGiven($version, 'Laura Pérez'), 6, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
    resultsAnswer(resultsGiven($version, 'Laura Pérez', state: 'open'), 6, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
    resultsAnswer(resultsGiven($version, 'Luis Mora'), 6, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
    $survey = $version->survey()->firstOrFail();

    $pool = ApplicationPool::byField($survey, 'f_teacher1', 'Laura Pérez');

    expect(count($pool->applications))->toBe(2)
        ->and(resultsByKey(ResultsBuilder::forPool($pool))['q_lab00001']->base)->toBe(6)
        ->and(ApplicationPool::byField($survey, 'f_nobody01', 'Laura Pérez')->applications)->toBe([]);
});

it('hides a summed question no application reached on its own', function (): void {
    $version = resultsSurvey();
    resultsAnswer(resultsGiven($version, 'Laura Pérez'), 4, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
    resultsAnswer(resultsGiven($version, 'Laura Pérez'), 4, ['q_lab00001' => 'no', 'q_nps00001' => 9]);

    $pool = resultsByKey(ResultsBuilder::forPool(ApplicationPool::byField($version->survey()->firstOrFail(), 'f_teacher1', 'Laura Pérez')));

    expect($pool['q_lab00001']->hidden)->toBeTrue()
        ->and($pool['q_lab00001']->base)->toBeNull();
});

it('gives the index of a sum of small applications from 30 answers in the sum, leaving out one under the minimum', function (): void {
    $version = resultsSurvey();
    foreach (range(1, 3) as $course) {
        resultsAnswer(resultsGiven($version, 'Laura Pérez'), 12, ['q_lab00001' => 'no', 'q_nps00001' => 10]);
    }
    resultsAnswer(resultsGiven($version, 'Laura Pérez'), 4, ['q_lab00001' => 'no', 'q_nps00001' => 1]);

    $nps = resultsByKey(ResultsBuilder::forPool(ApplicationPool::byField($version->survey()->firstOrFail(), 'f_teacher1', 'Laura Pérez')))['q_nps00001'];

    expect($nps->base)->toBe(36)
        ->and($nps->recommend)->toBe(['score' => 100, 'promoters' => 100, 'passives' => 0, 'detractors' => 0]);
});

it('gives only the distribution of a sum under 30 answers', function (): void {
    $version = resultsSurvey();
    resultsAnswer(resultsGiven($version, 'Laura Pérez'), 12, ['q_lab00001' => 'no', 'q_nps00001' => 10]);
    resultsAnswer(resultsGiven($version, 'Laura Pérez'), 12, ['q_lab00001' => 'no', 'q_nps00001' => 10]);

    $nps = resultsByKey(ResultsBuilder::forPool(ApplicationPool::byField($version->survey()->firstOrFail(), 'f_teacher1', 'Laura Pérez')))['q_nps00001'];

    expect($nps->base)->toBe(24)
        ->and($nps->recommend)->toBeNull()
        ->and($nps->options)->not->toBeNull();
});

it('never reveals an application under the minimum by subtracting two sums of the recommendation', function (): void {
    $version = resultsSurvey();
    resultsAnswer(resultsGiven($version, 'Laura Pérez'), 30, ['q_lab00001' => 'no', 'q_nps00001' => 10]);
    $small = resultsGiven($version, 'Laura Pérez');
    resultsAnswer($small, 4, ['q_lab00001' => 'no', 'q_nps00001' => 1]);
    $survey = $version->survey()->firstOrFail();

    $with = resultsByKey(ResultsBuilder::forPool(ApplicationPool::byField($survey, 'f_teacher1', 'Laura Pérez')))['q_nps00001'];
    $small->update(['field_values' => ['f_teacher1' => 'Otra persona']]);
    $without = resultsByKey(ResultsBuilder::forPool(ApplicationPool::byField($survey, 'f_teacher1', 'Laura Pérez')))['q_nps00001'];

    expect($with->base)->toBe(30)
        ->and($with->options)->toBe($without->options)
        ->and($with->recommend)->toBe($without->recommend);
});

it('never reads the identified answers for the sum or the trend of an anonymous survey', function (): void {
    $version = resultsSurvey();
    resultsAnswer(resultsGiven($version, 'Laura Pérez'), 6, ['q_lab00001' => 'no', 'q_nps00001' => 9]);
    $survey = $version->survey()->firstOrFail();

    $tables = resultsTablesRead(function () use ($survey): void {
        ResultsBuilder::forPool(ApplicationPool::byField($survey, 'f_teacher1', 'Laura Pérez'));
        ResultsBuilder::trend($survey, 'q_lab00001');
    });

    expect($tables)->toContain('survey_responses')
        ->and($tables)->not->toContain('survey_identified_responses');
});

it('sums an identified survey live, the open applications too', function (): void {
    $version = resultsSurvey(SurveyMode::Identified);
    $application = resultsGiven($version, 'Laura Pérez', state: 'open');
    IdentifiedResponse::factory()->named()->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'answers' => ['q_lab00001' => 'yes', 'q_nps00001' => 10]]);

    $pool = resultsByKey(ResultsBuilder::forPool(ApplicationPool::byField($version->survey()->firstOrFail(), 'f_teacher1', 'Laura Pérez')));

    expect($pool['q_lab00001']->base)->toBe(1)
        ->and($pool['q_nps00001']->recommend)->not->toBeNull();
});

/** @param  list<string>  $options */
function resultsTopicVersion(SurveyVersion $first, int $number, string $title, array $options): SurveyVersion
{
    return SurveyVersion::factory()->frozen()->create(['tenant_id' => $first->tenant_id, 'survey_id' => $first->survey_id, 'number' => $number, 'definition' => resultsTopicDefinition($title, $options)]);
}

/**
 * @param  list<string>  $options
 * @return array<string, mixed>
 */
function resultsTopicDefinition(string $title, array $options): array
{
    return ['fields' => [], 'sections' => [['key' => 's_topic001', 'title' => '', 'visibleWhen' => null, 'questions' => [
        ['key' => 'q_topic001', 'type' => 'single_choice', 'title' => $title, 'required' => true, 'options' => $options, 'allowOther' => false],
    ]]]];
}

it('follows a question across the closed applications, skipping one whose options changed and marking a changed wording', function (): void {
    $v1 = resultsSurvey();
    $v1->update(['definition' => resultsTopicDefinition('¿Qué tema?', ['Riesgos', 'Equipo'])]);
    $v2 = resultsTopicVersion($v1, 2, '¿Qué tema?', ['Riesgos', 'Equipo', 'Normas']);
    $v3 = resultsTopicVersion($v1, 3, '¿Qué tema le gustó más?', ['Riesgos', 'Equipo']);
    $first = resultsGiven($v1, 'Laura Pérez', '2027-01-10');
    resultsAnswer($first, 6, ['q_topic001' => 'Riesgos']);
    $few = resultsGiven($v1, 'Laura Pérez', '2027-02-10');
    resultsAnswer($few, 3, ['q_topic001' => 'Equipo']);
    resultsAnswer(resultsGiven($v2, 'Laura Pérez', '2027-03-10'), 6, ['q_topic001' => 'Normas']);
    $last = resultsGiven($v3, 'Laura Pérez', '2027-04-10');
    resultsAnswer($last, 5, ['q_topic001' => 'Equipo']);
    resultsAnswer(resultsGiven($v3, 'Laura Pérez', '2027-05-10', 'open'), 6, ['q_topic001' => 'Equipo']);

    $trend = ResultsBuilder::trend($v1->survey()->firstOrFail(), 'q_topic001');

    expect(array_column($trend, 'applicationId'))->toBe([$first->id, $few->id, $last->id])
        ->and(array_column($trend, 'closesOn'))->toBe(['2027-01-10', '2027-02-10', '2027-04-10'])
        ->and($trend[0]['name'])->toBe($first->name)
        ->and($trend[0]['value']?->wordingChanged)->toBeTrue()
        ->and($trend[0]['value']?->options[0])->toBe(['label' => 'Riesgos', 'count' => 6, 'pct' => 100])
        ->and($trend[1]['value'])->toBeNull()
        ->and($trend[2]['value']?->wordingChanged)->toBeFalse()
        ->and($trend[2]['value']?->title)->toBe('¿Qué tema le gustó más?')
        ->and(ResultsBuilder::trend($v1->survey()->firstOrFail(), 'q_missing1'))->toBe([]);
});

it('marks the sum when the wording of a question changed in one of its applications', function (): void {
    $v1 = resultsSurvey();
    $v1->update(['definition' => resultsTopicDefinition('¿Qué tema?', ['Riesgos', 'Equipo'])]);
    $v2 = resultsTopicVersion($v1, 2, '¿Qué tema le gustó más?', ['Riesgos', 'Equipo']);
    resultsAnswer(resultsGiven($v1, 'Laura Pérez'), 5, ['q_topic001' => 'Riesgos']);
    resultsAnswer(resultsGiven($v2, 'Laura Pérez'), 5, ['q_topic001' => 'Equipo']);

    $topic = ResultsBuilder::forPool(ApplicationPool::byField($v1->survey()->firstOrFail(), 'f_teacher1', 'Laura Pérez'))[0];

    expect($topic->base)->toBe(10)
        ->and($topic->title)->toBe('¿Qué tema le gustó más?')
        ->and($topic->wordingChanged)->toBeTrue();
});

it('refuses to show a closed anonymous application that lost its frozen minimum, rather than show it with none', function (): void {
    $application = resultsApplication();
    $application->forceFill(['min_group' => null])->save();

    expect(fn () => ResultsBuilder::forApplication($application))->toThrow(LogicException::class);
});

it('has no trend for an info block', function (): void {
    $version = resultsSurvey();
    resultsAnswer(resultsGiven($version, 'Laura Pérez'), 6, ['q_lab00001' => 'no', 'q_nps00001' => 9]);

    expect(ResultsBuilder::trend($version->survey()->firstOrFail(), 'q_welcome1'))->toBe([]);
});

it('does not cut an application by open link: only the roster carries a group', function (): void {
    $application = resultsApplication();
    $application->update(['entry' => EntryChannel::OpenLink]);
    resultsAnswer($application, 8, ['q_lab00001' => 'no', 'q_nps00001' => 9]);

    $lab = resultsByKey(ResultsBuilder::forApplication($application, CutAttribute::Area))['q_lab00001'];

    expect($lab->base)->toBe(8)
        ->and($lab->groups)->toBeNull()
        ->and($lab->hasHiddenGroups)->toBeFalse();
});

/**
 * Every shown count of the question, uncut and under each cut, two by two: none may differ from another by 1 to 4.
 *
 * @return list<int>
 */
function resultsShownCounts(Application $application, string $key): array
{
    $counts = [resultsByKey(ResultsBuilder::forApplication($application))[$key]->base];
    foreach (CutAttribute::cases() as $cut) {
        foreach (resultsByKey(ResultsBuilder::forApplication($application, $cut))[$key]->groups ?? [] as $group) {
            $counts[] = $group->base;
        }
    }

    return $counts;
}

/** @param  list<int>  $counts */
function resultsNoSmallDifference(array $counts): void
{
    foreach ($counts as $a) {
        foreach ($counts as $b) {
            expect(abs($a - $b) === 0 || abs($a - $b) >= 5)->toBeTrue('Two shown groups differ by '.abs($a - $b).': '.implode(', ', $counts));
        }
    }
}

it('never lets one cut be subtracted from another: Ventas (8) minus Norte (6) would be the 2 of Ventas in Corporativo', function (): void {
    $application = resultsApplication();
    [$north, $corporate] = WorkCenterFactory::new()->count(2)->create(['tenant_id' => $application->tenant_id]);
    [$sales, $admin] = AreaFactory::new()->count(2)->create(['tenant_id' => $application->tenant_id]);
    $answer = ['q_lab00001' => 'no', 'q_nps00001' => 9];
    $band = ['tenure_band' => TenureBand::OneToThree->value];
    resultsAnswer($application, 6, $answer, ['work_center_id' => $north->id, 'area_id' => $sales->id, ...$band]);
    resultsAnswer($application, 2, ['q_lab00001' => 'yes', 'q_nps00001' => 0, 'q_labok001' => 1], ['work_center_id' => $corporate->id, 'area_id' => $sales->id, ...$band]);
    resultsAnswer($application, 6, $answer, ['work_center_id' => $corporate->id, 'area_id' => $admin->id, ...$band]);

    resultsNoSmallDifference(resultsShownCounts($application, 'q_lab00001'));
    // The 2 join the company with one of the two cells of 6 (the tie is broken by key): the other one is still shown.
    expect(resultsByKey(ResultsBuilder::forApplication($application, CutAttribute::WorkCenter))['q_lab00001']->groups)->toHaveCount(1);
});

it('exports the same protected groups: no two groups of the CSV, under any cut, differ by 1 to 4 people', function (): void {
    $application = resultsApplication();
    [$north, $corporate] = WorkCenterFactory::new()->count(2)->create(['tenant_id' => $application->tenant_id]);
    [$sales, $admin] = AreaFactory::new()->count(2)->create(['tenant_id' => $application->tenant_id]);
    resultsAnswer($application, 6, ['q_lab00001' => 'no', 'q_nps00001' => 9], ['work_center_id' => $north->id, 'area_id' => $sales->id]);
    resultsAnswer($application, 2, ['q_lab00001' => 'yes', 'q_nps00001' => 0, 'q_labok001' => 1], ['work_center_id' => $corporate->id, 'area_id' => $sales->id]);
    resultsAnswer($application, 6, ['q_lab00001' => 'no', 'q_nps00001' => 9], ['work_center_id' => $corporate->id, 'area_id' => $admin->id]);

    $counts = [];
    foreach (CutAttribute::cases() as $cut) {
        $byGroup = [];
        foreach (array_slice(resolve(ResultsCsv::class)->application($application, $cut), 1) as [$group, $title, , $answers]) {
            if ($title === '¿Usó el laboratorio?') {
                $byGroup[$group] = ($byGroup[$group] ?? 0) + (int) $answers;
            }
        }
        array_push($counts, ...array_values($byGroup));
    }

    resultsNoSmallDifference($counts);
});

it('never lets the tenure cut be subtracted from the area cut: under one year (7) minus Soporte (6) would be 1 person', function (): void {
    $application = resultsApplication();
    [$support, $admin] = AreaFactory::new()->count(2)->create(['tenant_id' => $application->tenant_id]);
    $answer = ['q_lab00001' => 'no', 'q_nps00001' => 9];
    resultsAnswer($application, 6, $answer, ['area_id' => $support->id, 'tenure_band' => TenureBand::UnderOne->value]);
    resultsAnswer($application, 1, ['q_lab00001' => 'yes', 'q_nps00001' => 0, 'q_labok001' => 1], ['area_id' => $admin->id, 'tenure_band' => TenureBand::UnderOne->value]);
    resultsAnswer($application, 6, $answer, ['area_id' => $admin->id, 'tenure_band' => TenureBand::SixPlus->value]);

    resultsNoSmallDifference(resultsShownCounts($application, 'q_lab00001'));
});

it('generalizes the people who answered each question, so a skipped question cannot be subtracted either', function (): void {
    $application = resultsApplication();
    [$north, $corporate] = WorkCenterFactory::new()->count(2)->create(['tenant_id' => $application->tenant_id]);
    [$sales, $admin] = AreaFactory::new()->count(2)->create(['tenant_id' => $application->tenant_id]);
    $yes = ['q_lab00001' => 'yes', 'q_nps00001' => 9, 'q_labok001' => 5];
    // Every cell has 6 people, but only 2 of Ventas in Corporativo used the lab.
    resultsAnswer($application, 6, $yes, ['work_center_id' => $north->id, 'area_id' => $sales->id]);
    resultsAnswer($application, 2, $yes, ['work_center_id' => $corporate->id, 'area_id' => $sales->id]);
    resultsAnswer($application, 4, ['q_lab00001' => 'no', 'q_nps00001' => 9], ['work_center_id' => $corporate->id, 'area_id' => $sales->id]);
    resultsAnswer($application, 6, $yes, ['work_center_id' => $corporate->id, 'area_id' => $admin->id]);

    resultsNoSmallDifference(resultsShownCounts($application, 'q_labok001'));
});
