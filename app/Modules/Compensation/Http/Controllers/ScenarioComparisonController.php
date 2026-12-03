<?php

declare(strict_types=1);

namespace App\Modules\Compensation\Http\Controllers;

use App\Actions\RecordAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Compensation\Http\ScenarioRoute;
use App\Modules\Compensation\Models\Scenario;
use App\Modules\Compensation\Support\ScenarioComparison;
use App\Support\PrintedDocument;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Comparar escenarios»: two to four proposals side by side, by concept, on screen and as its printed document. Printing goes to
 * the trail and the log with the ids of the scenarios only; its folio comes from that entry.
 */
final class ScenarioComparisonController extends Controller
{
    /**
     * @param  mixed  $tenant  The company, already resolved by Tenancy from the URL; only routed through.
     */
    public function show(Request $request, mixed $tenant, ScenarioComparison $comparison): Response
    {
        [$ids, $scenarios] = $this->scenarios($request);

        return Inertia::render('compensation/scenario-compare', [
            ...$comparison->handle($scenarios),
            'printUrl' => route(ScenarioRoute::name(ScenarioRoute::source($request), 'compare.print'), [$tenant, 'ids' => $ids]),
        ]);
    }

    public function print(Request $request, ScenarioComparison $comparison, RecordAudit $audit, PrintedDocument $document, #[CurrentUser] User $user): View
    {
        [$ids, $scenarios] = $this->scenarios($request);
        $record = ['scenario_ids' => $ids];
        $entry = $audit->handle('compensation.comparison_printed', null, $record);
        Log::info('compensation.comparison_printed', $record);

        return view('compensation.compare-print', [
            ...$comparison->handle($scenarios),
            'sheet' => $document->sheet('CMP', $entry, 'Compensación', $user),
        ]);
    }

    /** @return array{list<string>, list<Scenario>} */
    private function scenarios(Request $request): array
    {
        Gate::authorize('view-compensation');

        /** @var array{ids: list<string>} $data */
        $data = $request->validate(['ids' => ['required', 'array', 'min:2', 'max:4'], 'ids.*' => ['required', 'uuid', 'distinct']]);
        $scenarios = [];

        foreach ($data['ids'] as $id) {
            $found = Scenario::query()->findOrFail($id);

            // A scenario of an average payroll and one of the roster are not weighed against each other.
            abort_unless($found->source === ScenarioRoute::source($request), 404);
            $scenarios[] = $found;
        }

        return [$data['ids'], $scenarios];
    }
}
