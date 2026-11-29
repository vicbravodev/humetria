<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Models\Area;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\Results\ResultsCsv;
use App\Modules\Tenancy\Enums\TenantRole;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/insights-helpers.php';

mutates(ResultsCsv::class);

/*
 * The CSV of the results of a survey: of an anonymous application (or a sum by a field), one row per question and option
 * under the very same minimums as the page, never a text nor a hidden group; of an identified application, one row per
 * response, by name. A typed value that starts like a formula is written as text. Each download goes to the audit log.
 */

beforeEach(function (): void {
    $this->tenant = surveysCompany();
    workIn($this->tenant);
});

function exportUrl(Survey $survey, Application $application, array $query = []): string
{
    return route('tenant.surveys.applications.export', [test()->tenant, $survey, $application->id, ...$query]);
}

/**
 * The rows of a downloaded CSV, its byte order mark left out.
 *
 * @return list<list<string>>
 */
function csvRows(TestResponse $response): array
{
    $content = (string) $response->streamedContent();
    expect($content)->toStartWith("\xEF\xBB\xBF");
    $lines = explode("\n", trim(substr($content, 3)));

    return array_map(fn (string $line): array => array_map(strval(...), str_getcsv($line, ',', '"', '')), $lines);
}

/**
 * A closed anonymous application cut by area: Producción (12) rates clarity 5, Almacén (10) 2, Mantenimiento (8) 4 and
 * Calidad (3) 4, the last under the minimum and Mantenimiento hidden with it; nobody answers the matrix; twelve texts.
 *
 * @return array{Survey, Application}
 */
function exportByArea(): array
{
    $survey = insightsSurvey(SurveyMode::Anonymous, insightsDefinition([null, 50]), test()->tenant);
    $application = insightsApplication($survey);
    foreach ([['Producción', 12, 5], ['Almacén', 10, 2], ['Mantenimiento', 8, 4], ['Calidad', 3, 4]] as [$name, $times, $clarity]) {
        $area = Area::factory()->create(['tenant_id' => test()->tenant->id, 'name' => $name]);
        insightsAnswer($application, $times, ['q_nps00001' => 8, 'q_clarity1' => $clarity, 'q_useful01' => 4], ['area_id' => $area->id]);
        Invitation::factory()->count($times)->create(['tenant_id' => test()->tenant->id, 'application_id' => $application->id, 'area_id' => $area->id, 'answered' => true]);
    }
    foreach (range(1, 12) as $i) {
        AnonymousComment::factory()->create(['tenant_id' => test()->tenant->id, 'application_id' => $application->id, 'question_key' => 'q_notes001', 'body' => "Comentario secreto {$i}"]);
    }

    return [$survey, $application];
}

describe('an anonymous application', function (): void {
    it('downloads one row per question and option, a hidden question with empty cells and no text', function (): void {
        [$survey, $application] = exportByArea();

        $response = $this->actingAs(ownerOf($this->tenant))->get(exportUrl($survey, $application))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertDownload("encuesta-{$application->id}.csv");
        $rows = csvRows($response);

        expect($rows[0])->toBe(['grupo', 'pregunta', 'opción', 'respuestas', 'porcentaje'])
            ->and($rows)->toContain(['Toda la aplicación', 'Explicó con claridad', '5', '12', '36'])
            ->and($rows)->toContain(['Toda la aplicación', 'Explicó con claridad', '2', '10', '30'])
            ->and($rows)->toContain(['Toda la aplicación', '¿Lo recomendaría?', '8', '33', '100'])
            ->and($rows)->toContain(['Toda la aplicación', 'Sobre el instructor', '', '', ''])
            // 11 points of the recommendation, 5 of each scale and the hidden matrix: one row each, never one per response.
            ->and($rows)->toHaveCount(1 + 11 + 5 + 5 + 1)
            ->and(collect($rows)->pluck(1)->all())->not->toContain('Comentarios');
        $content = (string) $response->streamedContent();
        expect($content)->not->toContain('Comentario secreto');
        foreach (AnonymousResponse::query()->pluck('id') as $id) {
            expect($content)->not->toContain($id);
        }
    });

    it('downloads the cut on screen with only the groups the page shows', function (): void {
        [$survey, $application] = exportByArea();

        $rows = csvRows($this->actingAs(ownerOf($this->tenant))->get(exportUrl($survey, $application, ['cut' => 'area']))->assertOk());

        expect($rows)->toContain(['Producción', 'Explicó con claridad', '5', '12', '100'])
            ->and($rows)->toContain(['Almacén', 'Explicó con claridad', '2', '10', '100'])
            ->and(collect($rows)->pluck(0)->unique()->sort()->values()->all())->toBe(['Almacén', 'Producción', 'Toda la aplicación', 'grupo']);
    });

    it('never reads the identified responses', function (): void {
        [$survey, $application] = exportByArea();

        $tables = insightsTablesRead(fn () => $this->actingAs(ownerOf($this->tenant))->get(exportUrl($survey, $application))->assertOk()->streamedContent());

        expect($tables)->toContain('survey_responses')->not->toContain('survey_identified_responses');
    });

    it('downloads nothing of an application that has not closed, without reading a response', function (string $state): void {
        $survey = insightsSurvey(SurveyMode::Anonymous, insightsDefinition(), $this->tenant);
        $application = insightsApplication($survey, state: $state);
        insightsResponses($application);

        $tables = insightsTablesRead(fn () => $this->actingAs(ownerOf($this->tenant))->get(exportUrl($survey, $application))->assertNotFound());

        expect($tables)->not->toContain('survey_responses', 'survey_comments')
            ->and(AuditEntry::query()->where('event', 'surveys.exported')->count())->toBe(0);
    })->with(['open', 'scheduled']);

    it('writes each download to the audit log and the log, with no answer', function (): void {
        [$survey, $application] = exportByArea();
        Log::spy();

        $this->actingAs($owner = ownerOf($this->tenant))->get(exportUrl($survey, $application, ['cut' => 'area']))->assertOk()->streamedContent();

        $entry = AuditEntry::query()->where('event', 'surveys.exported')->sole();
        expect($entry->subject_id)->toBe($application->id)
            ->and($entry->actor_id)->toBe($owner->id)
            ->and($entry->metadata)->toEqual(['survey_id' => $survey->id, 'scope' => 'application', 'cut' => 'area'])
            ->and(json_encode($entry->toArray()))->not->toContain('Comentario');
        Log::shouldHaveReceived('info')->with('surveys.exported', ['survey_id' => $survey->id, 'application_id' => $application->id, 'scope' => 'application', 'cut' => 'area'])->once();
    });
});

describe('who downloads', function (): void {
    it('answers 404 to whoever does not see the survey, to another company and to an application of another survey', function (): void {
        [$survey, $application] = exportByArea();
        $other = insightsSurvey(SurveyMode::Anonymous, null, $this->tenant);

        $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(exportUrl($survey, $application))->assertNotFound();
        $owner = ownerOf($this->tenant);
        $this->actingAs($owner)->get(exportUrl($other, $application))->assertNotFound();
        $b = surveysCompany();
        $alien = insightsSurvey(SurveyMode::Anonymous, null, $b);
        $alienApplication = insightsApplication($alien);
        workIn($this->tenant);
        $this->actingAs($owner)->get(route('tenant.surveys.applications.export', [$this->tenant, $alien, $alienApplication->id]))->assertNotFound();
        expect(AuditEntry::query()->where('event', 'surveys.exported')->count())->toBe(0);
    });

    it('answers 403 to a member without view-surveys', function (): void {
        [$survey, $application] = exportByArea();

        $this->actingAs(memberHolding($this->tenant, ['view-climate']))->get(exportUrl($survey, $application))->assertForbidden();
    });
});
