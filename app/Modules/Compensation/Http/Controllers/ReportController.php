<?php

declare(strict_types=1);

namespace App\Modules\Compensation\Http\Controllers;

use App\Actions\RecordAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Compensation\Actions\ListReportShares;
use App\Modules\Compensation\Actions\OpenReport;
use App\Modules\Compensation\Enums\ScenarioSource;
use App\Modules\Compensation\Http\ScenarioRoute;
use App\Modules\Compensation\Models\Scenario;
use App\Modules\Compensation\Support\ReportBuilder;
use App\Modules\Tenancy\Contracts\Companies;
use App\Support\PrintedDocument;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The report of a scenario, on screen and as its printed document: what it costs in the first year and over the years, with its
 * assumptions. Printing goes to the trail and the log with the id of the scenario only; its folio comes from that entry.
 */
final class ReportController extends Controller
{
    public function show(Request $request, mixed $tenant, string $scenario, OpenReport $open, ListReportShares $shares): Response|RedirectResponse
    {
        $found = $this->scenario($scenario);

        // The report of a scenario is at the pages of its kind: a link to the other ones follows it there.
        if ($found->source !== ScenarioRoute::source($request)) {
            return to_route(ScenarioRoute::name($found->source, 'report'), [$tenant, $found->id]);
        }

        $manages = Gate::allows('manage-compensation');

        return Inertia::render('compensation/report', [
            ...$open->handle($found),
            'can_manage' => $manages,
            // The annex lists people: an average payroll has none.
            'can_annex' => $manages && $found->source === ScenarioSource::Roster,
            'shares' => $manages ? $shares->handle($found->id) : null,
            'printUrl' => route(ScenarioRoute::name($found->source, 'report.print'), [$tenant, $found->id]),
        ]);
    }

    public function print(Request $request, mixed $tenant, string $scenario, ReportBuilder $builder, Companies $companies, RecordAudit $audit, PrintedDocument $document, #[CurrentUser] User $user): View|RedirectResponse
    {
        $found = $this->scenario($scenario);

        if ($found->source !== ScenarioRoute::source($request)) {
            return to_route(ScenarioRoute::name($found->source, 'report.print'), [$tenant, $found->id]);
        }

        $record = ['scenario_id' => $found->id];
        $entry = $audit->handle('compensation.report_printed', null, $record);
        Log::info('compensation.report_printed', $record);
        $company = $companies->current();

        return view('compensation.report-print', [
            'report' => $builder->build($found),
            // A union reads its proposal in agremiados, with the worker's gross against the company's cost (its screen does too).
            'union' => $company->isUnion(),
            'company' => $company->tradeName,
            'sheet' => $document->sheet('CMP', $entry, $found->name, $user),
            'sharedBy' => null,
        ]);
    }

    private function scenario(string $id): Scenario
    {
        Gate::authorize('view-compensation');

        return Scenario::query()->findOrFail($id);
    }
}
