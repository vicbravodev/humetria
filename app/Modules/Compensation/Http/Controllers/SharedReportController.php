<?php

declare(strict_types=1);

namespace App\Modules\Compensation\Http\Controllers;

use App\Actions\RecordAudit;
use App\Http\Controllers\Controller;
use App\Modules\Compensation\Models\ReportShare;
use App\Modules\Compensation\Models\Scenario;
use App\Modules\Compensation\Support\ReportBuilder;
use App\Modules\Compensation\Support\ShareMoments;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\GroupMinimums;
use App\Modules\Tenancy\Data\CompanySummary;
use App\Support\PrintedDocument;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The report of a scenario opened from a temporary link, with no account: the token is the credential. It shows the report
 * with the groups under the platform's minimum folded into «Otros», and no annex, on screen and as its printed document. A link
 * unknown, expired, revoked, of a blocked company, of one without Compensación or of a scenario that is gone opens the same page
 * that names no company, as a 404. Each opening and each printing go to the audit trail. Never indexed, never cached.
 */
final class SharedReportController extends Controller
{
    public function __construct(private readonly Companies $companies) {}

    public function show(Request $request, string $token, GroupMinimums $minimums, ReportBuilder $builder, RecordAudit $audit): Response
    {
        $open = $this->open($token);

        if ($open === null) {
            return self::unavailable($request);
        }

        [$share, $company, $scenario] = $open;
        $audit->handle('compensation.share_opened', metadata: ['scenario_id' => $scenario->id, 'share_id' => $share->id]);

        return self::private(Inertia::render('compensation/shared-report', [
            'company' => $company->tradeName,
            'expiresAt' => ShareMoments::text($share->expires_at),
            // What the company folds into «Otros» below, so the notice can say it with the real number.
            'minimum' => $minimums->current(),
            'report' => [...$builder->build($scenario, shared: true), 'can_annex' => false, 'can_manage' => false, 'shares' => null],
            'printUrl' => route('compensation.report.shared.print', $token),
        ])->toResponse($request));
    }

    public function print(Request $request, string $token, GroupMinimums $minimums, ReportBuilder $builder, RecordAudit $audit, PrintedDocument $document): Response
    {
        $open = $this->open($token);

        if ($open === null) {
            return self::unavailable($request);
        }

        [$share, $company, $scenario] = $open;
        $entry = $audit->handle('compensation.share_printed', metadata: ['scenario_id' => $scenario->id, 'share_id' => $share->id]);

        return self::private(response()->view('compensation.report-print', [
            'report' => $builder->build($scenario, shared: true),
            // A link opens the company's report, never the union's comparison of the worker's gross: as the shared screen.
            'union' => false,
            'company' => $company->tradeName,
            // Nobody signed in printed it: the sheet says from which link instead.
            'sheet' => $document->sheet('CMP', $entry, $scenario->name, null),
            'sharedBy' => ['expiresAt' => ShareMoments::text($share->expires_at), 'minimum' => $minimums->current()],
        ]));
    }

    /**
     * The link, its company and its scenario, when the link still opens a report.
     *
     * @return array{ReportShare, CompanySummary, Scenario}|null
     */
    private function open(string $token): ?array
    {
        // Read past the company scope: until the link is known, no company is.
        $share = ReportShare::query()->withoutGlobalScopes()->open()->where('token_hash', ReportShare::hashToken($token))->first();
        $company = $share === null ? null : $this->companies->enter($share->tenant_id);
        $scenario = $share === null || $company === null || $company->stopped('compensation') ? null : Scenario::query()->find($share->scenario_id);

        return $share === null || $company === null || $scenario === null ? null : [$share, $company, $scenario];
    }

    /** The same page whatever the reason a link opens nothing, naming no company, as a 404. */
    private static function unavailable(Request $request): Response
    {
        return self::private(Inertia::render('compensation/shared-report', ['company' => null, 'expiresAt' => null, 'minimum' => null, 'report' => null, 'printUrl' => null])->toResponse($request)->setStatusCode(404));
    }

    private static function private(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
