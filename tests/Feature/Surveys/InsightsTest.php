<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\CutAttribute;
use App\Modules\Surveys\Enums\FindingType;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\Results\ApplicationPool;
use App\Modules\Surveys\Support\Results\Finding;
use App\Modules\Surveys\Support\Results\Insights;
use App\Modules\Surveys\Support\Results\Scope;
use App\Modules\Tenancy\Models\Tenant;

require_once __DIR__.'/insights-helpers.php';

mutates(Insights::class, Finding::class, Scope::class);

/**
 * @param  list<Finding>  $findings
 * @return array<string, array{string, int|null, array<string, int|string>, string}> key, row, figures and impact by kind
 */
function findingsByType(array $findings): array
{
    $byType = [];
    foreach ($findings as $finding) {
        $byType[$finding->type->value] = [$finding->questionKey, $finding->row, $finding->numbers, $finding->impact];
    }

    return $byType;
}

/** `$favorable` of `$of` people rate clarity 5 and the rest 2, in the application, nobody answering the rest. */
function clarityResponses(Application $application, int $favorable, int $of, array $group = []): void
{
    insightsAnswer($application, $favorable, ['q_clarity1' => 5], $group);
    insightsAnswer($application, $of - $favorable, ['q_clarity1' => 2], $group);
}

function insightsCompanyOf(Application $application): Tenant
{
    return Tenant::query()->findOrFail($application->tenant_id);
}

it('finds the best and the worst rated, against the average, and what separates those who recommend', function (): void {
    $application = insightsApplication(insightsSurvey());
    insightsResponses($application);

    $findings = Insights::for($application);

    expect(findingsByType($findings))->toBe([
        'distinguishes' => ['q_clarity1', null, ['promoters' => 100, 'detractors' => 0, 'difference' => 100], 'high'],
        'opportunity' => ['q_matrix01', 1, ['favorable' => 40, 'average' => 75], 'high'],
        'strength' => ['q_useful01', null, ['favorable' => 100, 'average' => 75], 'high'],
    ])->and(array_map(fn (Finding $finding): FindingType => $finding->type, $findings))
        ->toBe([FindingType::Distinguishes, FindingType::Opportunity, FindingType::Strength]);
});

it('tells what distinguishes only when promoters, passives and detractors each reach the minimum and all of them 30', function (int $promoters, int $passives, int $detractors, bool $found): void {
    $application = insightsApplication(insightsSurvey());
    insightsResponses($application, $promoters, $passives, $detractors);

    expect(array_key_exists('distinguishes', findingsByType(Insights::for($application))))->toBe($found);
})->with([
    'passives one under the minimum' => [14, 4, 12, false],
    'passives at the minimum' => [13, 5, 12, true],
    'promoters one under the minimum' => [4, 14, 12, false],
    'detractors one under the minimum' => [14, 12, 4, false],
    '29 in all' => [12, 5, 12, false],
]);

it('leaves out of what distinguishes a question whose passives are under the minimum among those who answered it', function (): void {
    $application = insightsApplication(insightsSurvey());
    insightsResponses($application, extra: ['q_clarity1' => null]);
    // Clarity is answered by 12 who recommend, 4 passives and 12 who do not: the passives could be worked out.
    insightsAnswer($application, 12, ['q_nps00001' => 10, 'q_clarity1' => 5]);
    insightsAnswer($application, 4, ['q_nps00001' => 8, 'q_clarity1' => 5]);
    insightsAnswer($application, 12, ['q_nps00001' => 2, 'q_clarity1' => 1]);

    expect(findingsByType(Insights::for($application))['distinguishes'][0])->toBe('q_matrix01');
});

it('finds no distinguishing question when promoters and detractors rate it alike', function (): void {
    $application = insightsApplication(insightsSurvey());
    insightsAnswer($application, 12, ['q_nps00001' => 10, 'q_useful01' => 5]);
    insightsAnswer($application, 6, ['q_nps00001' => 8, 'q_useful01' => 5]);
    insightsAnswer($application, 12, ['q_nps00001' => 2, 'q_useful01' => 5]);

    expect(findingsByType(Insights::for($application)))->not->toHaveKey('distinguishes');
});

it('finds a change of 5 points against the application before, and none of 4', function (int $favorable, int $of, ?array $change): void {
    $survey = insightsSurvey();
    $before = insightsApplication($survey, daysAgo: 30);
    clarityResponses($before, 12, 20);
    $now = insightsApplication($survey, daysAgo: 1);
    clarityResponses($now, $favorable, $of);

    expect(findingsByType(Insights::for($now))['change'] ?? null)->toBe($change);
})->with([
    'up 5' => [13, 20, ['q_clarity1', null, ['from' => 60, 'to' => 65, 'difference' => 5], 'low']],
    'down 5' => [11, 20, ['q_clarity1', null, ['from' => 60, 'to' => 55, 'difference' => -5], 'low']],
    'up 4' => [16, 25, null],
    'down 4' => [14, 25, null],
]);

it('takes the biggest change, the main indicator among them, and none without an application before', function (): void {
    $survey = insightsSurvey();
    $before = insightsApplication($survey, daysAgo: 30);
    insightsResponses($before, 9, 6, 15);
    $now = insightsApplication($survey, daysAgo: 1);
    insightsResponses($now, 15, 6, 9);

    expect(findingsByType(Insights::for($now))['change'])->toBe(['q_nps00001', null, ['from' => -20, 'to' => 20, 'difference' => 40], 'high'])
        ->and(findingsByType(Insights::for($before)))->not->toHaveKey('change');
});

it('finds the widest gap between two groups of a cut, from 5 points, never with a group under the minimum', function (): void {
    $application = insightsApplication(insightsSurvey());
    clarityResponses($application, 13, 20, ['tenure_band' => 'lt1']);
    clarityResponses($application, 12, 20, ['tenure_band' => '1to3']);
    clarityResponses($application, 0, 4, ['tenure_band' => '3to6']);
    clarityResponses($application, 6, 6, ['tenure_band' => '6plus']);

    // 3to6 is under the minimum, and 6plus is hidden with it so it cannot be worked out: only lt1 and 1to3 are left.
    expect(findingsByType(Insights::for($application, CutAttribute::TenureBand))['gap'])
        ->toBe(['q_clarity1', null, ['high' => 65, 'low' => 60, 'difference' => 5, 'highGroup' => 'lt1', 'lowGroup' => '1to3'], 'low'])
        ->and(findingsByType(Insights::for($application)))->not->toHaveKey('gap');
});

it('finds no gap of 4 points', function (): void {
    $application = insightsApplication(insightsSurvey());
    clarityResponses($application, 16, 25, ['tenure_band' => 'lt1']);
    clarityResponses($application, 15, 25, ['tenure_band' => '1to3']);

    expect(findingsByType(Insights::for($application, CutAttribute::TenureBand)))->not->toHaveKey('gap');
});

it('finds nothing in an anonymous application still open, nor in one where every question is hidden', function (): void {
    $survey = insightsSurvey();
    $open = insightsApplication($survey, daysAgo: -3, state: 'open');
    insightsResponses($open);
    $few = insightsApplication($survey);
    insightsResponses($few, 2, 1, 1);

    expect(Insights::for($open))->toBe([])
        ->and(Insights::for($few))->toBe([]);
});

it('finds no opportunity when every question is rated alike, and takes the first of a tie', function (): void {
    $application = insightsApplication(insightsSurvey());
    insightsAnswer($application, 10, ['q_clarity1' => 5, 'q_useful01' => 5]);
    $low = insightsApplication(insightsSurvey(tenant: insightsCompanyOf($application)));
    insightsAnswer($low, 10, ['q_clarity1' => 2, 'q_useful01' => 2, 'q_matrix01' => [5, 5]]);

    expect(array_keys(findingsByType(Insights::for($application))))->toBe(['strength'])
        ->and(findingsByType(Insights::for($application))['strength'][0])->toBe('q_clarity1')
        ->and(findingsByType(Insights::for($low))['opportunity'][0])->toBe('q_clarity1')
        ->and(findingsByType(Insights::for($low))['strength'][0])->toBe('q_matrix01');
});

it('sizes the impact of a finding by its points: 15 high, 8 medium, under 8 low', function (int $favorable, string $impact): void {
    $application = insightsApplication(insightsSurvey());
    // Clarity against usefulness at 50: the strength is clarity above the average of both (80 against 65 is 15 points).
    clarityResponses($application, $favorable, 50);
    insightsAnswer($application, 10, ['q_useful01' => 5]);
    insightsAnswer($application, 10, ['q_useful01' => 2]);

    expect(findingsByType(Insights::for($application))['strength'][3])->toBe($impact);
})->with([[40, 'high'], [39, 'medium'], [33, 'medium'], [32, 'low']]);

it('sums a pool: its change from the first application to the last, and its gap against another value of the field', function (): void {
    $survey = insightsSurvey();
    $first = insightsApplication($survey, 30, fields: ['f_teacher1' => 'Laura']);
    $last = insightsApplication($survey, 10, fields: ['f_teacher1' => 'Laura']);
    $ricardo = insightsApplication($survey, 20, fields: ['f_teacher1' => 'Ricardo']);
    insightsResponses($first, 9, 6, 15);
    insightsResponses($last, 15, 6, 9);
    insightsResponses($ricardo, 6, 6, 18);

    $findings = findingsByType(Insights::forPool(ApplicationPool::byField($survey, 'f_teacher1', 'Laura')));

    expect($findings['change'])->toBe(['q_nps00001', null, ['from' => -20, 'to' => 20, 'difference' => 40], 'high'])
        ->and($findings['gap'])->toBe(['q_nps00001', null, ['high' => 0, 'low' => -40, 'difference' => 40, 'highGroup' => 'Laura', 'lowGroup' => 'Ricardo'], 'high'])
        ->and(Insights::forPool(ApplicationPool::byField($survey, 'f_teacher1', 'Nadie')))->toBe([]);
});

it('finds nothing in a sum of a survey that never launched a version', function (): void {
    $tenant = Tenant::factory()->create();
    workIn($tenant);
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id]);
    SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => insightsDefinition()]);
    $pool = ApplicationPool::byField($survey, 'f_teacher1', 'Laura');

    expect(Scope::pool($pool))->toBeNull()
        ->and(Insights::forPool($pool))->toBe([]);
});

it('orders the findings of the same impact: what distinguishes, the opportunity, the gap, the change and the strength', function (): void {
    $survey = insightsSurvey();
    insightsResponses(insightsApplication($survey, 30, fields: ['f_teacher1' => 'Laura']), 9, 6, 15);
    insightsResponses(insightsApplication($survey, 10, fields: ['f_teacher1' => 'Laura']), 15, 6, 9);
    insightsResponses(insightsApplication($survey, 20, fields: ['f_teacher1' => 'Ricardo']), 6, 6, 18);

    $findings = Insights::forPool(ApplicationPool::byField($survey, 'f_teacher1', 'Laura'));

    // All five weigh the same (high): only the order of the kinds sorts them.
    expect(array_map(fn (Finding $finding): array => [$finding->type, $finding->impact], $findings))->toBe([
        [FindingType::Distinguishes, 'high'],
        [FindingType::Opportunity, 'high'],
        [FindingType::Gap, 'high'],
        [FindingType::Change, 'high'],
        [FindingType::Strength, 'high'],
    ]);
});
