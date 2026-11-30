<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Http\Controllers\ExportController;
use App\Modules\Surveys\Http\Requests\ReadSurveyRequest;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\Results\ResultsCsv;
use App\Modules\Tenancy\Enums\TenantRole;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/insights-helpers.php';

mutates(ResultsCsv::class, ExportController::class, ReadSurveyRequest::class);

/*
 * The CSV of the results of a survey: of an anonymous application (or a sum by a field), one row per question and option
 * under the very same minimums as the page, never a text nor a hidden group; of an identified application, one row per
 * response, by name. A typed value that starts like a formula is written as text. Each download goes to the audit log.
 */

beforeEach(function (): void {
    $this->tenant = surveysCompany();
    workIn($this->tenant);
});

function surveyExportUrl(Survey $survey, Application $application, array $query = []): string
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

        $response = $this->actingAs(ownerOf($this->tenant))->get(surveyExportUrl($survey, $application))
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

        $rows = csvRows($this->actingAs(ownerOf($this->tenant))->get(surveyExportUrl($survey, $application, ['cut' => 'area']))->assertOk());

        expect($rows)->toContain(['Producción', 'Explicó con claridad', '5', '12', '100'])
            ->and($rows)->toContain(['Almacén', 'Explicó con claridad', '2', '10', '100'])
            ->and(collect($rows)->pluck(0)->unique()->sort()->values()->all())->toBe(['Almacén', 'Producción', 'Toda la aplicación', 'grupo']);
    });

    it('never reads the identified responses', function (): void {
        [$survey, $application] = exportByArea();

        $tables = insightsTablesRead(fn () => $this->actingAs(ownerOf($this->tenant))->get(surveyExportUrl($survey, $application))->assertOk()->streamedContent());

        expect($tables)->toContain('survey_responses')->not->toContain('survey_identified_responses');
    });

    it('downloads nothing of an application that has not closed, without reading a response', function (string $state): void {
        $survey = insightsSurvey(SurveyMode::Anonymous, insightsDefinition(), $this->tenant);
        $application = insightsApplication($survey, state: $state);
        insightsResponses($application);

        $tables = insightsTablesRead(fn () => $this->actingAs(ownerOf($this->tenant))->get(surveyExportUrl($survey, $application))->assertNotFound());

        expect($tables)->not->toContain('survey_responses', 'survey_comments')
            ->and(AuditEntry::query()->where('event', 'surveys.exported')->count())->toBe(0);
    })->with(['open', 'scheduled']);

    it('writes each download to the audit log and the log, with no answer', function (): void {
        [$survey, $application] = exportByArea();
        Log::spy();

        $this->actingAs($owner = ownerOf($this->tenant))->get(surveyExportUrl($survey, $application, ['cut' => 'area']))->assertOk()->streamedContent();

        $entry = AuditEntry::query()->where('event', 'surveys.exported')->sole();
        expect($entry->subject_id)->toBe($application->id)
            ->and($entry->actor_id)->toBe($owner->id)
            ->and($entry->metadata)->toEqual(['survey_id' => $survey->id, 'scope' => 'application', 'cut' => 'area'])
            ->and(json_encode($entry->toArray()))->not->toContain('Comentario');
        Log::shouldHaveReceived('info')->with('surveys.exported', ['survey_id' => $survey->id, 'application_id' => $application->id, 'scope' => 'application', 'cut' => 'area'])->once();
    });
});

/** @return array<string, mixed> */
function exportIdentifiedDefinition(): array
{
    return [
        'sections' => [['key' => 's_general1', 'title' => '', 'visibleWhen' => null, 'questions' => [
            ['key' => 'q_intro001', 'type' => 'info', 'title' => 'Bienvenida', 'required' => false],
            ['key' => 'q_clear001', 'type' => 'yes_no', 'title' => 'Puesto claro', 'required' => true],
            ['key' => 'q_induct01', 'type' => 'scale', 'title' => 'Inducción', 'required' => true, 'scaleLabels' => ['Nada', 'Mucho']],
            ['key' => 'q_notes001', 'type' => 'long_text', 'title' => 'Qué mejorarías', 'required' => false],
        ]]],
        'fields' => [],
        'mainQuestionKey' => 'q_induct01',
        'goal' => null,
    ];
}

describe('an identified application', function (): void {
    it('downloads one row per response, by name, with every answer written out', function (): void {
        $survey = insightsSurvey(SurveyMode::Identified, exportIdentifiedDefinition(), $this->tenant);
        $application = insightsApplication($survey, state: 'open');
        foreach (['Carmen Ibarra' => 4, 'Bruno Garza' => 5] as $name => $induction) {
            $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => $name]);
            IdentifiedResponse::factory()->create([
                'tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'employee_id' => $employee->id,
                'submitted_at' => '2026-11-22 03:00:00',
                'answers' => ['q_clear001' => 'yes', 'q_induct01' => $induction, 'q_notes001' => "Texto de {$name}"],
            ]);
        }

        $rows = csvRows($this->actingAs(ownerOf($this->tenant))->get(surveyExportUrl($survey, $application))->assertOk());

        // 03:00 UTC is still the 21st in Mexico City.
        expect($rows)->toBe([
            ['nombre', 'fecha', 'Puesto claro', 'Inducción', 'Qué mejorarías'],
            ['Bruno Garza', '2026-11-21', 'Sí', '5 de 5', 'Texto de Bruno Garza'],
            ['Carmen Ibarra', '2026-11-21', 'Sí', '4 de 5', 'Texto de Carmen Ibarra'],
        ]);
    });

    it('names by what was written who answered by open link, and leaves an unanswered question empty', function (): void {
        $survey = insightsSurvey(SurveyMode::Identified, exportIdentifiedDefinition(), $this->tenant);
        $application = insightsApplication($survey);
        $application->update(['entry' => 'open_link']);
        IdentifiedResponse::factory()->named('Zoe Ruiz')->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'submitted_at' => '2026-11-20 18:00:00', 'answers' => ['q_induct01' => 3]]);

        $rows = csvRows($this->actingAs(ownerOf($this->tenant))->get(surveyExportUrl($survey, $application))->assertOk());

        expect($rows[1])->toBe(['Zoe Ruiz', '2026-11-20', '', '3 de 5', '']);
    });

    it('writes as text whatever was typed that starts like a formula', function (): void {
        $survey = insightsSurvey(SurveyMode::Identified, exportIdentifiedDefinition(), $this->tenant);
        $application = insightsApplication($survey);
        $application->update(['entry' => 'open_link']);
        IdentifiedResponse::factory()->named('=CMD()')->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'submitted_at' => '2026-11-20 18:00:00', 'answers' => ['q_notes001' => '@SUM(A1)']]);

        $rows = csvRows($this->actingAs(ownerOf($this->tenant))->get(surveyExportUrl($survey, $application))->assertOk());

        expect($rows[1][0])->toBe("'=CMD()")->and($rows[1][4])->toBe("'@SUM(A1)");
    });

    it('writes a number answered as a plain number, a negative one too', function (): void {
        $definition = exportIdentifiedDefinition();
        $definition['sections'][0]['questions'][] = ['key' => 'q_balance1', 'type' => 'number', 'title' => 'Saldo de días', 'required' => false, 'min' => -10, 'max' => 10];
        $survey = insightsSurvey(SurveyMode::Identified, $definition, $this->tenant);
        $application = insightsApplication($survey);
        $application->update(['entry' => 'open_link']);
        IdentifiedResponse::factory()->named('Zoe Ruiz')->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'submitted_at' => '2026-11-20 18:00:00', 'answers' => ['q_balance1' => -5, 'q_notes001' => '-5 días']]);

        $rows = csvRows($this->actingAs(ownerOf($this->tenant))->get(surveyExportUrl($survey, $application))->assertOk());

        expect($rows[0][5])->toBe('Saldo de días')
            ->and($rows[1][5])->toBe('-5')
            ->and($rows[1][4])->toBe("'-5 días");
    });

    it('downloads nothing of a draft', function (): void {
        $survey = insightsSurvey(SurveyMode::Identified, exportIdentifiedDefinition(), $this->tenant);
        $application = insightsApplication($survey);
        $application->update(['status' => 'draft']);

        $this->actingAs(ownerOf($this->tenant))->get(surveyExportUrl($survey, $application))->assertNotFound();
    });

    it('writes each download to the audit log with no cut and no answer: an identified application is never cut', function (): void {
        $survey = insightsSurvey(SurveyMode::Identified, exportIdentifiedDefinition(), $this->tenant);
        $application = insightsApplication($survey);
        insightsAnswer($application, 1, ['q_notes001' => 'Texto privado']);

        $this->actingAs(ownerOf($this->tenant))->get(surveyExportUrl($survey, $application, ['cut' => 'area']))->assertOk()->streamedContent();

        $entry = AuditEntry::query()->where('event', 'surveys.exported')->sole();
        expect($entry->metadata)->toEqual(['survey_id' => $survey->id, 'scope' => 'application', 'cut' => null])
            ->and(json_encode($entry->toArray()))->not->toContain('Texto privado');
    });

    it('never reads the anonymous responses', function (): void {
        $survey = insightsSurvey(SurveyMode::Identified, exportIdentifiedDefinition(), $this->tenant);
        $application = insightsApplication($survey);
        insightsAnswer($application, 2, ['q_induct01' => 3]);

        $tables = insightsTablesRead(fn () => $this->actingAs(ownerOf($this->tenant))->get(surveyExportUrl($survey, $application))->assertOk()->streamedContent());

        expect($tables)->toContain('survey_identified_responses')->not->toContain('survey_responses', 'survey_comments');
    });
});

function poolExportUrl(Survey $survey, array $query = []): string
{
    return route('tenant.surveys.export', [test()->tenant, $survey, ...$query]);
}

/** Two closed courses of Laura Pérez, an open one of hers and a closed one of Ricardo Treviño. */
function exportPool(SurveyMode $mode): Survey
{
    $survey = insightsSurvey($mode, insightsDefinition([null, 50]), test()->tenant);
    insightsResponses(insightsApplication($survey, daysAgo: 40, fields: ['f_teacher1' => 'Laura Pérez']), 12, 6, 12);
    insightsResponses(insightsApplication($survey, daysAgo: 5, fields: ['f_teacher1' => 'Laura Pérez']), 18, 6, 6);
    insightsResponses(insightsApplication($survey, state: 'open', fields: ['f_teacher1' => 'Laura Pérez']), 6, 0, 0);
    insightsResponses(insightsApplication($survey, daysAgo: 10, fields: ['f_teacher1' => 'Ricardo Treviño']), 6, 6, 18);

    return $survey;
}

describe('a sum by a field', function (): void {
    it('downloads what the sum shows, one row per question and option, never a text', function (SurveyMode $mode, string $promoters, string $pct): void {
        $survey = exportPool($mode);

        $response = $this->actingAs(ownerOf($this->tenant))->get(poolExportUrl($survey, ['field' => 'f_teacher1', 'value' => 'Laura Pérez']))
            ->assertOk()
            ->assertDownload("encuesta-{$survey->id}-suma.csv");
        $rows = csvRows($response);

        // An anonymous sum leaves out the open application; an identified one is read live.
        expect($rows[0])->toBe(['grupo', 'pregunta', 'opción', 'respuestas', 'porcentaje'])
            ->and($rows)->toContain(['Toda la suma', '¿Lo recomendaría?', '10', $promoters, $pct])
            ->and(collect($rows)->pluck(1)->all())->not->toContain('Comentarios')
            ->and(collect($rows)->pluck(0)->unique()->values()->all())->toBe(['grupo', 'Toda la suma']);
    })->with([
        'anonymous' => [SurveyMode::Anonymous, '30', '50'],
        'identified' => [SurveyMode::Identified, '36', '55'],
    ]);

    it('writes a question without options, a number of an identified sum, as one row with only how many answered it', function (): void {
        $definition = insightsDefinition([null, 50]);
        $definition['sections'][0]['questions'][] = ['key' => 'q_days0001', 'type' => 'number', 'title' => 'Días de práctica', 'required' => false, 'min' => 0, 'max' => 30];
        $survey = insightsSurvey(SurveyMode::Identified, $definition, $this->tenant);
        insightsResponses(insightsApplication($survey, daysAgo: 5, fields: ['f_teacher1' => 'Laura Pérez']), 2, 2, 2, ['q_days0001' => 3]);

        $rows = csvRows($this->actingAs(ownerOf($this->tenant))->get(poolExportUrl($survey, ['field' => 'f_teacher1', 'value' => 'Laura Pérez']))->assertOk());

        expect(array_values(array_filter($rows, fn (array $row): bool => $row[1] === 'Días de práctica')))->toBe([['Toda la suma', 'Días de práctica', '', '6', '']]);
    });

    it('downloads nothing until a field of the survey and a value with results are chosen, without reading a response', function (array $query): void {
        $survey = exportPool(SurveyMode::Anonymous);

        $tables = insightsTablesRead(fn () => $this->actingAs(ownerOf($this->tenant))->get(poolExportUrl($survey, $query))->assertNotFound());

        expect($tables)->not->toContain('survey_responses', 'survey_comments', 'survey_identified_responses')
            ->and(AuditEntry::query()->where('event', 'surveys.exported')->count())->toBe(0);
    })->with([
        'nothing' => [[]],
        'a field without a value' => [['field' => 'f_teacher1']],
        'a field the survey lacks' => [['field' => 'f_missing1', 'value' => 'Laura Pérez']],
        'a value with no application' => [['field' => 'f_teacher1', 'value' => 'Nadie']],
    ]);

    it('writes each download to the audit log and the log, with the field and no answer', function (): void {
        $survey = exportPool(SurveyMode::Anonymous);
        Log::spy();

        $this->actingAs($owner = ownerOf($this->tenant))->get(poolExportUrl($survey, ['field' => 'f_teacher1', 'value' => 'Laura Pérez']))->assertOk()->streamedContent();

        $entry = AuditEntry::query()->where('event', 'surveys.exported')->sole();
        expect($entry->subject_id)->toBe($survey->id)
            ->and($entry->actor_id)->toBe($owner->id)
            ->and($entry->metadata)->toEqual(['survey_id' => $survey->id, 'scope' => 'pool', 'field' => 'f_teacher1']);
        Log::shouldHaveReceived('info')->with('surveys.exported', ['survey_id' => $survey->id, 'scope' => 'pool', 'field' => 'f_teacher1'])->once();
    });

    it('answers 404 to whoever does not see the survey', function (): void {
        $survey = exportPool(SurveyMode::Anonymous);

        $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(poolExportUrl($survey, ['field' => 'f_teacher1', 'value' => 'Laura Pérez']))->assertNotFound();
    });
});

describe('who downloads', function (): void {
    it('answers 404 to whoever does not see the survey, to another company and to an application of another survey', function (): void {
        [$survey, $application] = exportByArea();
        $other = insightsSurvey(SurveyMode::Anonymous, null, $this->tenant);

        $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(surveyExportUrl($survey, $application))->assertNotFound();
        $owner = ownerOf($this->tenant);
        $this->actingAs($owner)->get(surveyExportUrl($other, $application))->assertNotFound();
        $b = surveysCompany();
        $alien = insightsSurvey(SurveyMode::Anonymous, null, $b);
        $alienApplication = insightsApplication($alien);
        workIn($this->tenant);
        $this->actingAs($owner)->get(route('tenant.surveys.applications.export', [$this->tenant, $alien, $alienApplication->id]))->assertNotFound();
        expect(AuditEntry::query()->where('event', 'surveys.exported')->count())->toBe(0);
    });

    it('answers 403 to a member without view-surveys', function (): void {
        [$survey, $application] = exportByArea();

        $this->actingAs(memberHolding($this->tenant, ['view-climate']))->get(surveyExportUrl($survey, $application))->assertForbidden();
    });
});
