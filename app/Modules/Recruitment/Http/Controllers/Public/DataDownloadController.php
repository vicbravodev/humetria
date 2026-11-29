<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Public;

use App\Modules\Recruitment\Actions\ExportCandidateData;
use App\Modules\Recruitment\Http\Middleware\ResolveCareersTenant;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Support\DataDownloadLinks;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The link of the answer to a request for access (R27): opening it shows «Descargar mis datos» and spends nothing; the
 * button spends it and downloads the copy, audited as an export by the candidate. A link that no longer works, of any cause,
 * is one screen: the person asks the company to send it again.
 */
final readonly class DataDownloadController
{
    public function __construct(private DataDownloadLinks $links) {}

    public function enter(Request $request, string $company, string $token): Response
    {
        return $this->page($request, ! $this->links->opens($token));
    }

    public function download(Request $request, string $company, string $token, ExportCandidateData $export): Response
    {
        $answered = $this->links->spend($token);
        // Someone blocked meanwhile too: the answer is owed until the retention erases them (and their request with them).
        $candidate = $answered === null ? null : Candidate::query()->find($answered->candidate_id);

        if ($candidate === null) {
            return $this->page($request, true);
        }

        return $export->handle($candidate, null);
    }

    private function page(Request $request, bool $expired): Response
    {
        $response = Inertia::render('recruitment/public/data-download', ['company' => ResolveCareersTenant::company($request)->tradeName, 'expired' => $expired])
            ->toResponse($request)->setStatusCode($expired ? 410 : 200);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
