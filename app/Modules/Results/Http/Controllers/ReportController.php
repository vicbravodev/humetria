<?php

declare(strict_types=1);

namespace App\Modules\Results\Http\Controllers;

use App\Actions\RecordAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Campaigns\Contracts\CampaignRecords;
use App\Modules\Campaigns\Data\CampaignRecord;
use App\Modules\Results\Actions\SaveReportDetails;
use App\Modules\Results\Enums\ShareDuration;
use App\Modules\Results\Http\Requests\ReportDetailsRequest;
use App\Modules\Results\Models\ReportShare;
use App\Modules\Results\Support\ReportBuilder;
use App\Modules\Results\Support\ResultsClock;
use App\Modules\Results\Support\RiskLevels;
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
 * The 7.7 report of a closed evaluation, on screen and as its printed document. Every role reads it; those who manage campaigns
 * fill in its parts. A campaign with no report (open, a Guía I campaign, another company's) is not found. Printing goes to the
 * trail and the log with the id of the campaign only; its folio comes from that entry.
 */
final class ReportController extends Controller
{
    private const int SHARES_PER_PAGE = 10;

    public function __construct(private readonly CampaignRecords $campaigns) {}

    public function show(Request $request, mixed $tenant, string $campaign, ReportBuilder $builder, RecordAudit $audit): Response
    {
        [$found, $guide] = $this->find($campaign);
        $audit->handle('results.report_viewed', metadata: ['campaign_id' => $found->id]);
        $report = $builder->build($found, $guide);
        $canEdit = $request->user()?->can('manage-campaigns') ?? false;

        return Inertia::render('results/report', [
            'campaignId' => $found->id,
            'report' => $report,
            'printUrl' => route('tenant.campaigns.report.print', [$tenant, $found->id]),
            'levels' => RiskLevels::catalog(),
            'canEdit' => $canEdit,
            'form' => $canEdit ? ReportBuilder::form($report) : null,
            'durations' => $canEdit ? ShareDuration::catalog() : null,
            // The links that still open, newest first, only for those who may revoke them.
            'shares' => $canEdit ? ReportShare::query()->where('campaign_id', $found->id)->open()->orderByDesc('created_at')->orderByDesc('id')
                ->paginate(self::SHARES_PER_PAGE, ['id', 'created_at', 'expires_at'], 'shares')->withQueryString()
                ->through(fn (ReportShare $share): array => ['id' => $share->id, 'createdAt' => ResultsClock::moment($share->created_at), 'expiresAt' => ResultsClock::moment($share->expires_at)]) : null,
        ]);
    }

    public function print(mixed $tenant, string $campaign, ReportBuilder $builder, RecordAudit $audit, PrintedDocument $document, #[CurrentUser] User $user): View
    {
        [$found, $guide] = $this->find($campaign);
        $record = ['campaign_id' => $found->id];
        $entry = $audit->handle('results.report_printed', metadata: $record);
        Log::info('results.report_printed', $record);
        $report = $builder->build($found, $guide);

        return view('results.report-print', [
            'report' => $report,
            'levels' => RiskLevels::catalog(),
            'sheet' => $document->sheet('N035', $entry, $report['center']['name'], $user),
        ]);
    }

    public function update(ReportDetailsRequest $request, mixed $tenant, string $campaign, SaveReportDetails $save): RedirectResponse
    {
        Gate::authorize('manage-campaigns');
        [$found] = $this->find($campaign);
        $user = $request->user();
        abort_if($user === null, 403);

        $save->handle($found->id, $request->details(), $user->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Informe guardado.']);

        return redirect()->route('tenant.campaigns.report', [$tenant, $found->id]);
    }

    /**
     * @return array{CampaignRecord, string}
     */
    private function find(string $id): array
    {
        $campaign = $this->campaigns->find($id);
        $guide = $campaign === null ? null : ReportBuilder::guideOf($campaign);

        return $campaign !== null && $guide !== null ? [$campaign, $guide] : abort(404);
    }
}
