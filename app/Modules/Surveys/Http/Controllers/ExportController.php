<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Actions\RecordAudit;
use App\Http\Controllers\Controller;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Http\Requests\ReadSurveyRequest;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use App\Modules\Surveys\Support\Results\ApplicationAnswers;
use App\Modules\Surveys\Support\Results\ResultsCsv;
use App\Modules\Surveys\Support\ResultsPage;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads what the results of a survey show, as a CSV, under the very same minimums and one cut at a time: for whoever
 * sees the survey, and only once there is something to read. Every download is audited, with no answer.
 */
final class ExportController extends Controller
{
    public function __construct(private readonly RecordAudit $audit, private readonly ResultsCsv $csv) {}

    public function application(ReadSurveyRequest $request, mixed $tenant, string $survey, string $application): StreamedResponse
    {
        $seen = $request->survey();
        $exported = $seen->applications()->findOrFail($application);
        abort_unless(ApplicationAnswers::hasResults($exported, $seen->mode), 404);

        // Only an anonymous roster application is cut, as on its page: the audit says the cut that was downloaded.
        $cut = $seen->mode === SurveyMode::Anonymous && $exported->entry === EntryChannel::Roster ? $request->cut() : null;
        $rows = $seen->mode === SurveyMode::Identified ? $this->csv->responses($exported) : $this->csv->application($exported, $cut);
        Log::info('surveys.exported', ['survey_id' => $seen->id, 'application_id' => $exported->id, 'scope' => 'application', 'cut' => $cut?->value]);
        $this->audit->handle('surveys.exported', $exported, ['survey_id' => $seen->id, 'scope' => 'application', 'cut' => $cut?->value]);

        return self::download($rows, "encuesta-{$exported->id}.csv");
    }

    /** The sum of the survey over its applications with one value of a field (`?field=&value=`), as its page shows it. */
    public function pool(ReadSurveyRequest $request, mixed $tenant, string $survey): StreamedResponse
    {
        $seen = $request->survey();
        $version = $seen->versions()->whereNotNull('frozen_at')->orderByDesc('number')->first();
        $field = $request->string('field')->toString();
        $pool = ResultsPage::chosenPool($seen, $version === null ? null : SurveyDefinition::fromArray($version->definition, $seen->mode), $field, $request->string('value')->trim()->toString());
        abort_if($pool === null || ResultsPage::summed($seen, $pool) === [], 404);

        $rows = $this->csv->pool($pool);
        Log::info('surveys.exported', ['survey_id' => $seen->id, 'scope' => 'pool', 'field' => $field]);
        $this->audit->handle('surveys.exported', $seen, ['survey_id' => $seen->id, 'scope' => 'pool', 'field' => $field]);

        return self::download($rows, "encuesta-{$seen->id}-suma.csv");
    }

    /** @param  list<list<string>>  $rows */
    private static function download(array $rows, string $name): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            // The byte order mark lets Excel read the accents.
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
