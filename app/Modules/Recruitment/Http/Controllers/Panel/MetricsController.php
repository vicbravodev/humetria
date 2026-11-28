<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Modules\Recruitment\Support\MetricsPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Métricas de reclutamiento (design §6.8), for whoever sees recruitment: counts of processes, never who, so they need no
 * minimum per group. Filtered from the address by center, area of the vacancy and period.
 */
final readonly class MetricsController
{
    public function __invoke(Request $request, MetricsPage $page): Response
    {
        Gate::authorize('view-recruitment');

        return Inertia::render('recruitment/metrics', [
            ...$page->show(
                $request->string('period')->toString(),
                $request->string('center')->toString(),
                $request->string('area')->trim()->limit(160, '')->toString(),
            ),
            // The evidence of the NMX-R-025 carries the kits and the tabulator: what only whoever writes vacancies sees.
            'canExportEvidence' => Gate::allows('manage-vacancies'),
        ]);
    }
}
