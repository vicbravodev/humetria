<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Support\Results\ApplicationPool;
use App\Modules\Surveys\Support\Results\MainIndicator;
use App\Modules\Surveys\Support\Results\ResultsBuilder;
use App\Modules\Surveys\Support\Results\Scope;

require_once __DIR__.'/insights-helpers.php';

mutates(MainIndicator::class, Scope::class);

/** $promoters answers of 10, $passives of 8 and $detractors of 3 to the recommendation of the application, with `$extra`. */
function indicatorScores(App\Modules\Surveys\Models\Application $application, int $promoters, int $passives, int $detractors, array $extra = []): void
{
    insightsAnswer($application, $promoters, ['q_nps00001' => 10, ...$extra]);
    insightsAnswer($application, $passives, ['q_nps00001' => 8, ...$extra]);
    insightsAnswer($application, $detractors, ['q_nps00001' => 3, ...$extra]);
}

it('leads with the recommendation index of the first recommendation, from 30 answers on', function (): void {
    $survey = insightsSurvey();
    $application = insightsApplication($survey);
    indicatorScores($application, 15, 6, 8);

    $under = MainIndicator::for($application);
    insightsAnswer($application, 1, ['q_nps00001' => 3]);
    $indicator = MainIndicator::for($application);

    expect($under)->toBeNull()
        ->and($indicator?->questionKey)->toBe('q_nps00001')
        ->and($indicator?->value)->toBe(20)
        ->and($indicator?->goal)->toBeNull()
        ->and($indicator?->status)->toBeNull()
        ->and($indicator?->delta)->toBeNull();
});

it('meets its goal from the goal on, and stays below it one point under', function (int $goal, string $status): void {
    $survey = insightsSurvey(definition: insightsDefinition([null, $goal]));
    $application = insightsApplication($survey);
    indicatorScores($application, 15, 6, 9);

    expect(MainIndicator::for($application)?->value)->toBe(20)
        ->and(MainIndicator::for($application)?->goal)->toBe($goal)
        ->and(MainIndicator::for($application)?->status)->toBe($status);
})->with([[20, 'met'], [21, 'below'], [-100, 'met'], [100, 'below']]);

it('reads the favorable share of a scale or a matrix chosen as the main question', function (string $key, array $answers, int $value): void {
    $survey = insightsSurvey(definition: insightsDefinition([$key, 50]));
    $application = insightsApplication($survey);
    insightsAnswer($application, 3, ['q_nps00001' => 9, ...$answers[0]]);
    insightsAnswer($application, 2, ['q_nps00001' => 9, ...$answers[1]]);

    expect(MainIndicator::for($application)?->value)->toBe($value)
        ->and(MainIndicator::for($application)?->status)->toBe($value >= 50 ? 'met' : 'below');
})->with([
    'a scale' => ['q_clarity1', [['q_clarity1' => 4], ['q_clarity1' => 2]], 60],
    'a matrix' => ['q_matrix01', [['q_matrix01' => [5, 1]], ['q_matrix01' => [2, 2]]], 30],
]);

it('shows nothing of a main question under the minimum per group', function (): void {
    $survey = insightsSurvey(definition: insightsDefinition(['q_clarity1', null]));
    $application = insightsApplication($survey, minGroup: 5);
    insightsAnswer($application, 4, ['q_nps00001' => 9, 'q_clarity1' => 5]);

    expect(MainIndicator::for($application))->toBeNull();
});

it('compares with the application before it when that one shows the same question', function (): void {
    $survey = insightsSurvey();
    $before = insightsApplication($survey, daysAgo: 20);
    $now = insightsApplication($survey, daysAgo: 1);
    indicatorScores($before, 12, 6, 12);
    indicatorScores($now, 15, 6, 9);

    expect(MainIndicator::previous($now)?->id)->toBe($before->id)
        ->and(MainIndicator::previous($before))->toBeNull()
        ->and(MainIndicator::for($now, $before)?->delta)->toBe(20)
        ->and(MainIndicator::for($before, $now)?->delta)->toBe(-20);
});

it('does not compare with an application that hid the question or that asks another one', function (): void {
    $survey = insightsSurvey();
    $hidden = insightsApplication($survey, daysAgo: 20);
    $now = insightsApplication($survey, daysAgo: 1);
    indicatorScores($hidden, 10, 5, 10);
    indicatorScores($now, 15, 6, 9);

    expect(MainIndicator::for($now, $hidden)?->delta)->toBeNull();

    $other = insightsSurvey(definition: insightsDefinition(['q_clarity1', null]), tenant: App\Modules\Tenancy\Models\Tenant::query()->findOrFail($survey->tenant_id));
    $scale = insightsApplication($other);
    insightsAnswer($scale, 5, ['q_nps00001' => 9, 'q_clarity1' => 5]);
    expect(MainIndicator::for($now, $scale)?->delta)->toBeNull();
});

it('takes as the one before only an earlier application with results: never a draft, nor an anonymous one still open', function (): void {
    $survey = insightsSurvey();
    $closed = insightsApplication($survey, daysAgo: 30);
    insightsApplication($survey, daysAgo: 20, state: 'open');
    $now = insightsApplication($survey, daysAgo: 1);
    insightsApplication($survey, daysAgo: -5, state: 'open');

    expect(MainIndicator::previous($now)?->id)->toBe($closed->id);
});

it('has no indicator for an anonymous application still open, nor for a survey without a main question', function (): void {
    $survey = insightsSurvey();
    $open = insightsApplication($survey, daysAgo: -3, state: 'open');
    indicatorScores($open, 30, 0, 0);

    $definition = insightsDefinition();
    $definition['sections'][0]['questions'] = array_slice($definition['sections'][0]['questions'], 1, 1);
    $plain = insightsApplication(insightsSurvey(definition: $definition, tenant: App\Modules\Tenancy\Models\Tenant::query()->findOrFail($survey->tenant_id)));
    insightsAnswer($plain, 30, ['q_clarity1' => 5]);

    expect(MainIndicator::for($open))->toBeNull()
        ->and(MainIndicator::for($plain))->toBeNull();
});

it('reads an identified survey live, with no floor for the index', function (): void {
    $survey = insightsSurvey(SurveyMode::Identified);
    $application = insightsApplication($survey, daysAgo: -3, state: 'open');
    insightsAnswer($application, 1, ['q_nps00001' => 10]);

    expect(MainIndicator::for($application)?->value)->toBe(100);
});

it('sums a pool and compares it with another value of the field', function (): void {
    $survey = insightsSurvey();
    $laura = [insightsApplication($survey, 30, fields: ['f_teacher1' => 'Laura']), insightsApplication($survey, 10, fields: ['f_teacher1' => 'Laura'])];
    $ricardo = insightsApplication($survey, 20, fields: ['f_teacher1' => 'Ricardo']);
    indicatorScores($laura[0], 10, 2, 3);
    indicatorScores($laura[1], 10, 3, 2);
    indicatorScores($ricardo, 12, 6, 12);

    $indicator = MainIndicator::forPool(ApplicationPool::byField($survey, 'f_teacher1', 'Laura'), ApplicationPool::byField($survey, 'f_teacher1', 'Ricardo'));

    expect($indicator?->value)->toBe(50)
        ->and($indicator?->delta)->toBe(50)
        ->and(MainIndicator::forPool(ApplicationPool::byField($survey, 'f_teacher1', 'Nadie')))->toBeNull();
});

it('breaks a tie of closing days by which application was made first, whatever their ids', function (): void {
    $survey = insightsSurvey();
    $this->travel(-2)->days();
    $earlier = insightsApplication($survey, daysAgo: -1);
    $earlier->forceFill(['id' => 'ffffffff-ffff-4fff-8fff-ffffffffffff'])->save();
    $this->travelBack();
    $later = insightsApplication($survey, daysAgo: 1);
    $later->forceFill(['id' => '00000000-0000-4000-8000-000000000000'])->save();

    expect(MainIndicator::previous($later)?->id)->toBe($earlier->id)
        ->and(MainIndicator::previous($earlier))->toBeNull();
});

it('orders a sum and its trend as «la anterior» does: by closing day, then by which application was made first', function (): void {
    $survey = insightsSurvey(SurveyMode::Anonymous, insightsDefinition([null, 50]));
    $this->travel(-2)->days();
    $earlier = insightsApplication($survey, daysAgo: -1, fields: ['f_teacher1' => 'Laura']);
    $earlier->forceFill(['id' => 'ffffffff-ffff-4fff-8fff-ffffffffffff'])->save();
    $this->travelBack();
    $later = insightsApplication($survey, daysAgo: 1, fields: ['f_teacher1' => 'Laura']);
    $later->forceFill(['id' => '00000000-0000-4000-8000-000000000000'])->save();
    insightsResponses($earlier);
    insightsResponses($later);

    expect(array_map(fn ($application): string => $application->id, ApplicationPool::byField($survey, 'f_teacher1', 'Laura')->applications))->toBe([$earlier->id, $later->id])
        ->and(array_column(ResultsBuilder::trend($survey, 'q_nps00001'), 'applicationId'))->toBe([$earlier->id, $later->id]);
});
