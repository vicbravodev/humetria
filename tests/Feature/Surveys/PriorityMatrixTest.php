<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\PriorityQuadrant;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Support\Results\ApplicationPool;
use App\Modules\Surveys\Support\Results\PriorityMatrix;
use App\Modules\Surveys\Support\Results\Scope;

require_once __DIR__.'/insights-helpers.php';

mutates(PriorityMatrix::class, Scope::class);

/**
 * Responses that move together with the recommendation: those who recommend (10) rate clarity 5 and the rows of the
 * instructor 5 and 4, the passives (8) 4, 5 and 3, those who do not (3) 2, 4 and 2; usefulness is 4 or 5 in every group alike.
 *
 * @param  array<string, mixed>  $extra
 */
function matrixResponses(Application $application, int $promoters = 12, int $passives = 6, int $detractors = 12, array $extra = []): void
{
    foreach ([[10, 5, [5, 4], $promoters], [8, 4, [5, 3], $passives], [3, 2, [4, 2], $detractors]] as [$score, $clarity, $matrix, $times]) {
        $useful = intdiv($times, 2);
        insightsAnswer($application, $useful, ['q_nps00001' => $score, 'q_clarity1' => $clarity, 'q_useful01' => 4, 'q_matrix01' => $matrix, ...$extra]);
        insightsAnswer($application, $times - $useful, ['q_nps00001' => $score, 'q_clarity1' => $clarity, 'q_useful01' => 5, 'q_matrix01' => $matrix, ...$extra]);
    }
}

/** @return array<string, array{float, PriorityQuadrant}> weight and box by question key and row */
function matrixPoints(?PriorityMatrix $matrix): array
{
    $points = [];
    foreach ($matrix->points ?? [] as $point) {
        $points[$point['questionKey'].($point['row'] === null ? '' : ".{$point['row']}")] = [$point['weight'], $point['quadrant'], $point['favorable']];
    }

    return $points;
}

it('weighs each scale and matrix row on the recommendation and puts it in its box, with 30 responses', function (): void {
    $application = insightsApplication(insightsSurvey());
    matrixResponses($application);

    $matrix = PriorityMatrix::for($application);

    expect($matrix?->average)->toBe(75.0)
        ->and($matrix?->medianWeight)->toBe(0.975)
        ->and(matrixPoints($matrix))->toBe([
            'q_clarity1' => [1.0, PriorityQuadrant::ImproveFirst, 60],
            'q_useful01' => [0.0, PriorityQuadrant::Secondary, 100],
            'q_matrix01.0' => [0.97, PriorityQuadrant::Secondary, 100],
            'q_matrix01.1' => [0.98, PriorityQuadrant::ImproveFirst, 40],
        ]);
});

it('draws nothing with 29 responses', function (): void {
    $application = insightsApplication(insightsSurvey());
    matrixResponses($application, detractors: 11);

    expect(PriorityMatrix::for($application))->toBeNull();
});

it('leaves out a question hidden under the minimum, one fewer than 30 answered with the main question, and one that never varies', function (): void {
    $application = insightsApplication(insightsSurvey());
    matrixResponses($application, extra: ['q_useful01' => null]);
    // Four more say how useful it was: hidden under the minimum of 5.
    insightsAnswer($application, 4, ['q_nps00001' => 9, 'q_clarity1' => 5, 'q_useful01' => 5, 'q_matrix01' => [5, 5]]);

    $tenant = App\Modules\Tenancy\Models\Tenant::query()->findOrFail($application->tenant_id);
    $fewer = insightsApplication(insightsSurvey(tenant: $tenant));
    matrixResponses($fewer, extra: ['q_useful01' => null]);
    insightsAnswer($fewer, 15, ['q_nps00001' => 9, 'q_useful01' => 4]);
    insightsAnswer($fewer, 14, ['q_nps00001' => 2, 'q_useful01' => 5]);

    $flat = insightsApplication(insightsSurvey(tenant: $tenant));
    matrixResponses($flat, extra: ['q_useful01' => 5]);

    expect(array_keys(matrixPoints(PriorityMatrix::for($application))))->toBe(['q_clarity1', 'q_matrix01.0', 'q_matrix01.1'])
        ->and(array_keys(matrixPoints(PriorityMatrix::for($fewer))))->toBe(['q_clarity1', 'q_matrix01.0', 'q_matrix01.1'])
        ->and(array_keys(matrixPoints(PriorityMatrix::for($flat))))->toBe(['q_clarity1', 'q_matrix01.0', 'q_matrix01.1']);
});

it('never weighs over fewer responses than the minimum per group, when it is above 30', function (): void {
    $application = insightsApplication(insightsSurvey(), minGroup: 40);
    insightsAnswer($application, 18, ['q_nps00001' => 10, 'q_clarity1' => 5, 'q_useful01' => 5]);
    insightsAnswer($application, 17, ['q_nps00001' => 2, 'q_clarity1' => 1, 'q_useful01' => 5]);
    // 5 more rate only usefulness and 5 only clarity: each question has 40, but only 35 answered it with the recommendation.
    insightsAnswer($application, 5, ['q_nps00001' => 9, 'q_useful01' => 4]);
    insightsAnswer($application, 5, ['q_clarity1' => 4]);

    expect(array_keys(matrixPoints(PriorityMatrix::for($application))))->toBe(['q_useful01']);
});

it('weighs on a scale chosen as the main question, leaving it out of its own matrix', function (): void {
    $application = insightsApplication(insightsSurvey(definition: insightsDefinition(['q_clarity1', null])));
    matrixResponses($application);

    expect(array_keys(matrixPoints(PriorityMatrix::for($application))))->toBe(['q_useful01', 'q_matrix01.0', 'q_matrix01.1']);
});

it('weighs on a matrix chosen as the main question by the mean of its rows', function (): void {
    $application = insightsApplication(insightsSurvey(definition: insightsDefinition(['q_matrix01', null])));
    matrixResponses($application);

    expect(matrixPoints(PriorityMatrix::for($application)))->toBe([
        'q_clarity1' => [1.0, PriorityQuadrant::ImproveFirst, 60],
        'q_useful01' => [0.0, PriorityQuadrant::Secondary, 100],
    ]);
});

it('draws nothing for an anonymous application still open, nor for a survey without a main question', function (): void {
    $open = insightsApplication(insightsSurvey(), daysAgo: -3, state: 'open');
    matrixResponses($open);

    $definition = insightsDefinition();
    array_shift($definition['sections'][0]['questions']);
    $plain = insightsApplication(insightsSurvey(definition: $definition, tenant: App\Modules\Tenancy\Models\Tenant::query()->findOrFail($open->tenant_id)));
    matrixResponses($plain, extra: ['q_nps00001' => null]);

    expect(PriorityMatrix::for($open))->toBeNull()
        ->and(PriorityMatrix::for($plain))->toBeNull();
});

it('asks an identified survey for 30 responses too', function (): void {
    $survey = insightsSurvey(SurveyMode::Identified);
    $few = insightsApplication($survey, daysAgo: -3, state: 'open');
    matrixResponses($few, detractors: 11);
    $enough = insightsApplication($survey, daysAgo: -3, state: 'open');
    matrixResponses($enough);

    expect(PriorityMatrix::for($few))->toBeNull()
        ->and(PriorityMatrix::for($enough)?->points)->toHaveCount(4);
});

it('weighs a pool over the responses of the applications that entered both questions', function (): void {
    $survey = insightsSurvey();
    $first = insightsApplication($survey, 30, fields: ['f_teacher1' => 'Laura']);
    $second = insightsApplication($survey, 10, fields: ['f_teacher1' => 'Laura']);
    matrixResponses($first, 6, 3, 6);
    matrixResponses($second, 6, 3, 6);
    // A third application where only 4 rated clarity: its clarity enters no sum.
    $third = insightsApplication($survey, 5, fields: ['f_teacher1' => 'Laura']);
    insightsAnswer($third, 26, ['q_nps00001' => 10, 'q_useful01' => 4, 'q_matrix01' => [1, 1]]);
    insightsAnswer($third, 4, ['q_nps00001' => 0, 'q_clarity1' => 5, 'q_useful01' => 5, 'q_matrix01' => [1, 1]]);

    $points = matrixPoints(PriorityMatrix::for(ApplicationPool::byField($survey, 'f_teacher1', 'Laura')));

    // The rows of the third application pull the matrix down: clarity is now above the average.
    expect($points['q_clarity1'])->toBe([1.0, PriorityQuadrant::Maintain, 60])
        ->and($points)->toHaveKeys(['q_useful01', 'q_matrix01.0', 'q_matrix01.1']);
});
