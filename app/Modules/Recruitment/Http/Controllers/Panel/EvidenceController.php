<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Modules\Recruitment\Actions\ExportEvidencePack;
use App\Modules\Recruitment\Support\MetricsPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The evidence of the NMX-R-025 for the period chosen in Métricas (12 months at most), for whoever manages vacancies: it
 * carries the interview kits and the tabulator, which only they see. The center and area of the page do not narrow it:
 * the norm asks for the company's recruitment as a whole.
 */
final readonly class EvidenceController
{
    public function __invoke(Request $request, MetricsPage $page, ExportEvidencePack $export): StreamedResponse
    {
        Gate::authorize('manage-vacancies');
        [, $from, $to] = $page->period($request->string('period')->toString());

        return $export->handle($from, $to);
    }
}
