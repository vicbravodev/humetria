<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;

/*
 * What the tests of the reading layer (main indicator, priority matrix, findings) share: a course evaluation with a
 * recommendation, two scales, a matrix and a text, the field «Instructor», and its applications and responses.
 */

/**
 * @param  array{string|null, int|null}  $main  the main question (null: the first recommendation) and its goal
 * @return array<string, mixed>
 */
function insightsDefinition(array $main = [null, null]): array
{
    $scale = fn (string $key, string $title): array => ['key' => $key, 'type' => 'scale', 'title' => $title, 'required' => false, 'scaleLabels' => ['Nada', 'Mucho']];

    return [
        'sections' => [['key' => 's_general1', 'title' => '', 'visibleWhen' => null, 'questions' => [
            ['key' => 'q_nps00001', 'type' => 'recommend', 'title' => '¿Lo recomendaría?', 'required' => true],
            $scale('q_clarity1', 'Explicó con claridad'),
            $scale('q_useful01', 'Fue útil para su trabajo'),
            ['key' => 'q_matrix01', 'type' => 'matrix', 'title' => 'Sobre el instructor', 'required' => false, 'rows' => ['Dominaba el tema', 'Resolvió las dudas'], 'scaleLabels' => ['Nada', 'Mucho']],
            ['key' => 'q_notes001', 'type' => 'long_text', 'title' => 'Comentarios', 'required' => false],
        ]]],
        'fields' => [['key' => 'f_teacher1', 'label' => 'Instructor', 'required' => false]],
        'mainQuestionKey' => $main[0],
        'goal' => $main[1],
    ];
}

/**
 * A survey of `$tenant` (a new company unless given), the current one, with its first version launched.
 *
 * @param  array<string, mixed>|null  $definition
 */
function insightsSurvey(SurveyMode $mode = SurveyMode::Anonymous, ?array $definition = null, ?Tenant $tenant = null): Survey
{
    $tenant ??= Tenant::factory()->create();
    workIn($tenant);
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'mode' => $mode]);
    SurveyVersion::factory()->frozen()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => $definition ?? insightsDefinition()]);

    return $survey;
}

/**
 * An application of the survey's latest version, closed `$daysAgo` days ago unless said, with its frozen minimum.
 *
 * @param  array<string, string>  $fields
 */
function insightsApplication(Survey $survey, int $daysAgo = 1, string $state = 'closed', int $minGroup = 5, array $fields = []): Application
{
    $version = $survey->versions()->orderByDesc('number')->firstOrFail();

    return Application::factory()->{$state}()->create([
        'tenant_id' => $survey->tenant_id,
        'version_id' => $version->id,
        'opens_on' => now()->subDays($daysAgo + 14)->toDateString(),
        'closes_on' => now()->subDays($daysAgo)->toDateString(),
        'min_group' => $minGroup,
        'field_values' => $fields,
    ]);
}

/**
 * `$times` responses with these answers to the application, in the table of its survey's mode.
 *
 * @param  array<string, mixed>  $answers
 * @param  array<string, string>  $group  the group columns of an anonymous response (area_id, work_center_id, tenure_band)
 */
function insightsAnswer(Application $application, int $times, array $answers, array $group = []): void
{
    if ($times === 0) {
        return;
    }
    if ($application->survey()->firstOrFail()->mode === SurveyMode::Anonymous) {
        AnonymousResponse::factory()->count($times)->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'answers' => $answers, ...$group]);

        return;
    }
    IdentifiedResponse::factory()->named()->count($times)->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'answers' => $answers]);
}

/**
 * Responses that move together with the recommendation: those who recommend (10) rate clarity 5 and the rows of the
 * instructor 5 and 4, the passives (8) 4, 5 and 3, those who do not (3) 2, 4 and 2; usefulness is 4 or 5 in every group alike.
 *
 * @param  array<string, mixed>  $extra
 */
function insightsResponses(Application $application, int $promoters = 12, int $passives = 6, int $detractors = 12, array $extra = []): void
{
    foreach ([[10, 5, [5, 4], $promoters], [8, 4, [5, 3], $passives], [3, 2, [4, 2], $detractors]] as [$score, $clarity, $matrix, $times]) {
        $useful = intdiv($times, 2);
        insightsAnswer($application, $useful, ['q_nps00001' => $score, 'q_clarity1' => $clarity, 'q_useful01' => 4, 'q_matrix01' => $matrix, ...$extra]);
        insightsAnswer($application, $times - $useful, ['q_nps00001' => $score, 'q_clarity1' => $clarity, 'q_useful01' => 5, 'q_matrix01' => $matrix, ...$extra]);
    }
}

/**
 * The tables of the module the queries of `$read` touched.
 *
 * @return list<string>
 */
function insightsTablesRead(Closure $read): array
{
    $tables = [];
    DB::listen(function ($query) use (&$tables): void {
        preg_match_all('/(?:from|join)\s+"?(survey_[a-z_]+)"?/i', $query->sql, $matches);
        array_push($tables, ...$matches[1]);
    });
    $read();

    return array_values(array_unique($tables));
}
