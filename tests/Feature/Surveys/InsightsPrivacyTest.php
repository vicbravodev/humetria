<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\CutAttribute;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Support\Results\ApplicationPool;
use App\Modules\Surveys\Support\Results\Finding;
use App\Modules\Surveys\Support\Results\Insights;
use App\Modules\Surveys\Support\Results\MainIndicator;
use App\Modules\Surveys\Support\Results\PriorityMatrix;

require_once __DIR__.'/insights-helpers.php';

mutates(Insights::class, PriorityMatrix::class, MainIndicator::class);

/*
 * The reading layer adds no way around the minimums of the results: what it says comes from results that may be shown, and
 * an anonymous survey is read only from its anonymous tables.
 */

/** @return list<string> every question a finding or a point of the matrix speaks of */
function insightsSubjects(array $findings, ?PriorityMatrix $matrix): array
{
    return [
        ...array_map(fn (Finding $finding): string => $finding->questionKey, $findings),
        ...array_column($matrix->points ?? [], 'questionKey'),
    ];
}

it('reads an anonymous survey only from its anonymous tables', function (): void {
    $survey = insightsSurvey();
    $before = insightsApplication($survey, 30, fields: ['f_teacher1' => 'Laura']);
    $application = insightsApplication($survey, 1, fields: ['f_teacher1' => 'Laura']);
    matrixResponses($before);
    matrixResponses($application);
    $pool = ApplicationPool::byField($survey, 'f_teacher1', 'Laura');

    $tables = insightsTablesRead(function () use ($application, $before, $pool): void {
        Insights::for($application, CutAttribute::TenureBand);
        Insights::forPool($pool);
        PriorityMatrix::for($application);
        PriorityMatrix::for($pool);
        MainIndicator::for($application, MainIndicator::previous($application) ?? $before);
        MainIndicator::forPool($pool);
    });

    expect($tables)->toContain('survey_responses')
        ->not->toContain('survey_identified_responses')
        ->not->toContain('survey_invitations');
});

it('reads an identified survey only from its identified table', function (): void {
    $survey = insightsSurvey(SurveyMode::Identified);
    $application = insightsApplication($survey, -3, 'open', fields: ['f_teacher1' => 'Laura']);
    matrixResponses($application);
    $pool = ApplicationPool::byField($survey, 'f_teacher1', 'Laura');

    $tables = insightsTablesRead(function () use ($application, $pool): void {
        Insights::for($application);
        Insights::forPool($pool);
        PriorityMatrix::for($application);
        MainIndicator::forPool($pool);
    });

    expect($tables)->toContain('survey_identified_responses')
        ->not->toContain('survey_responses')
        ->not->toContain('survey_comments');
});

it('never speaks of a question fewer people than the minimum answered', function (): void {
    $application = insightsApplication(insightsSurvey());
    matrixResponses($application, extra: ['q_useful01' => null]);
    insightsAnswer($application, 4, ['q_nps00001' => 10, 'q_useful01' => 1]);

    expect(insightsSubjects(Insights::for($application, CutAttribute::TenureBand), PriorityMatrix::for($application)))
        ->not->toBeEmpty()
        ->not->toContain('q_useful01');
});

it('says nothing of an anonymous application still open', function (): void {
    $application = insightsApplication(insightsSurvey(), daysAgo: -3, state: 'open');
    matrixResponses($application);

    expect(Insights::for($application, CutAttribute::TenureBand))->toBe([])
        ->and(PriorityMatrix::for($application))->toBeNull()
        ->and(MainIndicator::for($application))->toBeNull();
});

it('lets no application into the findings of a sum where it hid the question, nor one still open', function (): void {
    $survey = insightsSurvey();
    $shown = insightsApplication($survey, 30, fields: ['f_teacher1' => 'Laura']);
    matrixResponses($shown);
    $pool = ApplicationPool::byField($survey, 'f_teacher1', 'Laura');
    $alone = [Insights::forPool($pool), PriorityMatrix::for($pool), MainIndicator::forPool($pool)];

    // Four rated clarity 1 in a second application, and an open one answered everything badly.
    $hidden = insightsApplication($survey, 10, fields: ['f_teacher1' => 'Laura']);
    insightsAnswer($hidden, 4, ['q_clarity1' => 1]);
    $open = insightsApplication($survey, -3, 'open', fields: ['f_teacher1' => 'Laura']);
    insightsAnswer($open, 30, ['q_nps00001' => 0, 'q_clarity1' => 1, 'q_useful01' => 1, 'q_matrix01' => [1, 1]]);
    $pool = ApplicationPool::byField($survey, 'f_teacher1', 'Laura');

    expect([Insights::forPool($pool), PriorityMatrix::for($pool), MainIndicator::forPool($pool)])->toEqual($alone);
});

it('never shows the gap of a group under the minimum, nor of the one hidden so it cannot be worked out', function (): void {
    $application = insightsApplication(insightsSurvey());
    insightsAnswer($application, 20, ['q_clarity1' => 5], ['tenure_band' => 'lt1']);
    insightsAnswer($application, 20, ['q_clarity1' => 4], ['tenure_band' => '1to3']);
    insightsAnswer($application, 4, ['q_clarity1' => 1], ['tenure_band' => '3to6']);

    // 3to6 is under 5, and one more is hidden with it: one group is left, and there is no gap.
    expect(array_map(fn (Finding $finding): string => $finding->type->value, Insights::for($application, CutAttribute::TenureBand)))
        ->not->toContain('gap');
});
