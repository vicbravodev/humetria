<?php

declare(strict_types=1);

namespace App\Modules\Results\Http\Controllers;

use App\Actions\RecordAudit;
use App\Http\Controllers\Controller;
use App\Modules\Campaigns\Contracts\CampaignRecords;
use App\Modules\Campaigns\Data\CampaignRecord;
use App\Modules\Results\Models\ReportShare;
use App\Modules\Results\Support\ReportBuilder;
use App\Modules\Results\Support\ResultsClock;
use App\Modules\Results\Support\RiskLevels;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Data\CompanySummary;
use App\Support\PrintedDocument;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * An evaluation's report opened from a temporary link, with no account: the token is the credential. It shows the
 * report and nothing of the Guía I, on screen and as its printed document. A link unknown, expired, revoked, or of a blocked
 * company opens the same page that names no company, as a 404. Each opening and each printing go to the audit trail. Never
 * indexed, never cached.
 */
final class SharedReportController extends Controller
{
    public function __construct(private readonly Companies $companies, private readonly CampaignRecords $campaigns) {}

    public function show(Request $request, string $token, ReportBuilder $builder, RecordAudit $audit): Response
    {
        $open = $this->open($token);

        if ($open === null) {
            return self::unavailable($request);
        }

        [$share, $company, $campaign, $guide] = $open;
        $audit->handle('results.share_opened', metadata: ['campaign_id' => $campaign->id, 'share_id' => $share->id]);

        return self::private(Inertia::render('results/shared-report', [
            'company' => $company->tradeName,
            'expiresAt' => ResultsClock::moment($share->expires_at),
            'report' => $builder->build($campaign, $guide),
            'levels' => RiskLevels::catalog(),
            'printUrl' => route('report.shared.print', $token),
        ])->toResponse($request));
    }

    public function print(Request $request, string $token, ReportBuilder $builder, RecordAudit $audit, PrintedDocument $document): Response
    {
        $open = $this->open($token);

        if ($open === null) {
            return self::unavailable($request);
        }

        [$share, $company, $campaign, $guide] = $open;
        $entry = $audit->handle('results.share_printed', metadata: ['campaign_id' => $campaign->id, 'share_id' => $share->id]);
        $report = $builder->build($campaign, $guide);

        return self::private(response()->view('results.report-print', [
            'report' => $report,
            'levels' => RiskLevels::catalog(),
            // Nobody signed in printed it: the sheet says from which link instead.
            'sheet' => $document->sheet('N035', $entry, $report['center']['name'], null),
            'sharedBy' => ['company' => $company->tradeName, 'expiresAt' => ResultsClock::moment($share->expires_at)],
        ]));
    }

    /**
     * The link, its company and its evaluation, when the link still opens a report.
     *
     * @return array{ReportShare, CompanySummary, CampaignRecord, string}|null
     */
    private function open(string $token): ?array
    {
        // Read past the company scope: until the link is known, no company is.
        $share = ReportShare::query()->withoutGlobalScopes()->open()->where('token_hash', ReportShare::hashToken($token))->first();
        $company = $share === null ? null : $this->companies->enter($share->tenant_id);
        $campaign = $share === null || $company === null || $company->stopped('nom035') ? null : $this->campaigns->find($share->campaign_id);
        $guide = $campaign === null ? null : ReportBuilder::guideOf($campaign);

        return $share === null || $company === null || $campaign === null || $guide === null ? null : [$share, $company, $campaign, $guide];
    }

    /** The same page whatever the reason a link opens nothing, naming no company, as a 404. */
    private static function unavailable(Request $request): Response
    {
        return self::private(Inertia::render('results/shared-report', ['company' => null, 'expiresAt' => null, 'report' => null, 'levels' => [], 'printUrl' => null])->toResponse($request)->setStatusCode(404));
    }

    private static function private(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
