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
    insightsResponses($before);
    insightsResponses($application);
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
    insightsResponses($application);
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
    insightsResponses($application, extra: ['q_useful01' => null]);
    insightsAnswer($application, 4, ['q_nps00001' => 10, 'q_useful01' => 1]);

    expect(insightsSubjects(Insights::for($application, CutAttribute::TenureBand), PriorityMatrix::for($application)))
        ->not->toBeEmpty()
        ->not->toContain('q_useful01');
});

it('says nothing of an anonymous application still open', function (): void {
    $application = insightsApplication(insightsSurvey(), daysAgo: -3, state: 'open');
    insightsResponses($application);

    expect(Insights::for($application, CutAttribute::TenureBand))->toBe([])
        ->and(PriorityMatrix::for($application))->toBeNull()
        ->and(MainIndicator::for($application))->toBeNull();
});

it('lets no application into the findings of a sum where it hid the question, nor one still open', function (): void {
    $survey = insightsSurvey();
    $shown = insightsApplication($survey, 30, fields: ['f_teacher1' => 'Laura']);
    insightsResponses($shown);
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

it('lets no application into what distinguishes a sum where its own segments are under its minimum', function (): void {
    $survey = insightsSurvey();
    $shown = insightsApplication($survey, 30, fields: ['f_teacher1' => 'Laura']);
    insightsResponses($shown);
    $alone = findingsOf(Insights::forPool(ApplicationPool::byField($survey, 'f_teacher1', 'Laura')));

    // Only 3 who recommend rate clarity in the second application, opposite to the first: subtracting would tell them apart.
    $small = insightsApplication($survey, 10, fields: ['f_teacher1' => 'Laura']);
    insightsAnswer($small, 3, ['q_nps00001' => 10, 'q_clarity1' => 1]);
    insightsAnswer($small, 12, ['q_nps00001' => 8, 'q_clarity1' => 5]);
    insightsAnswer($small, 15, ['q_nps00001' => 2, 'q_clarity1' => 5]);

    expect(findingsOf(Insights::forPool(ApplicationPool::byField($survey, 'f_teacher1', 'Laura')))['distinguishes'])->toBe($alone['distinguishes']);
});

it('holds the segments of a sum to the strictest minimum among its applications', function (): void {
    $survey = insightsSurvey();
    $five = insightsApplication($survey, 30, minGroup: 5, fields: ['f_teacher1' => 'Laura']);
    insightsResponses($five, 13, 5, 12);
    $pool = fn (): ApplicationPool => ApplicationPool::byField($survey, 'f_teacher1', 'Laura');
    $before = findingsOf(Insights::forPool($pool()));
    // A second application, with a minimum of 10, answered only the recommendation.
    $ten = insightsApplication($survey, 10, minGroup: 10, fields: ['f_teacher1' => 'Laura']);
    insightsAnswer($ten, 30, ['q_nps00001' => 10]);

    expect($before)->toHaveKey('distinguishes')
        ->and(findingsOf(Insights::forPool($pool())))->not->toHaveKey('distinguishes');
});

/**
 * @param  list<Finding>  $findings
 * @return array<string, array{string, int|null, array<string, int|string>}>
 */
function findingsOf(array $findings): array
{
    $byType = [];
    foreach ($findings as $finding) {
        $byType[$finding->type->value] = [$finding->questionKey, $finding->row, $finding->numbers];
    }

    return $byType;
}

it('lets no application weigh in a sum with fewer responses to both questions than its minimum', function (): void {
    $survey = insightsSurvey();
    $shown = insightsApplication($survey, 30, fields: ['f_teacher1' => 'Laura']);
    insightsResponses($shown);
    $weight = fn (): mixed => collect(PriorityMatrix::for(ApplicationPool::byField($survey, 'f_teacher1', 'Laura'))->points ?? [])->firstWhere('questionKey', 'q_clarity1')['weight'] ?? null;
    $alone = $weight();

    // Both questions reach 5 in the second application, but only 4 answered both, against the grain.
    $small = insightsApplication($survey, 10, fields: ['f_teacher1' => 'Laura']);
    insightsAnswer($small, 5, ['q_nps00001' => 9]);
    insightsAnswer($small, 5, ['q_clarity1' => 4]);
    insightsAnswer($small, 4, ['q_nps00001' => 0, 'q_clarity1' => 5]);

    expect($alone)->toBe(1.0)
        ->and($weight())->toBe($alone);
});
