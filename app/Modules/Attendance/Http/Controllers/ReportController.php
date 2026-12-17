<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\AuditReport;
use App\Modules\Attendance\Actions\BuildAuthorityReport;
use App\Modules\Attendance\Data\AuthorityRow;
use App\Modules\Attendance\Http\Requests\ReportRequest;
use App\Modules\Attendance\Support\AuthorityCsv;
use App\Modules\Attendance\Support\AuthorityJson;
use App\Modules\Attendance\Support\AuthorityPdf;
use App\Modules\Attendance\Support\PanelScope;
use App\Modules\Attendance\Support\PrintableReport;
use App\Modules\Attendance\Support\ReportPages;
use App\Modules\Attendance\Support\ReportPdfs;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CompanyBranding;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use App\Support\PrintedDocument;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The report for the authority (LFT art. 132-XXXIV): owner and hr see it and download it; a viewer gets a 403, a center that
 * is not one in use of the company a 404, as all of it for a union.
 */
final readonly class ReportController
{
    public function __construct(private WorkCenters $workCenters, private Timezones $timezones, private Companies $companies, private CompanyBranding $branding) {}

    /** How long a report stays seen by whoever opened it: its pages, searches and filters in that time are the same view. */
    private const int VIEW_MINUTES = 30; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * The page; a center's report goes to the audit trail (AuditReport) whatever page, search or filter opens it, once per
     * person, center and period every 30 minutes. A period too long for the screen offers only the CSV: it reads no marks,
     * so it is no view (the download is audited on its own).
     */
    public function show(ReportRequest $request, ReportPages $pages, AuditReport $audit): Response
    {
        $center = PanelScope::center($this->workCenters, $request->centerId());
        [$from, $to] = $request->hasPeriod() ? [$request->from(), $request->to()] : ReportPages::lastWeek($center === null ? $this->timezones->forTenant() : $this->timezones->forCenter($center->id));
        $onlyDownload = $request->onlyDownload();

        // The page's poll while a PDF is prepared asks only for its state: the report is not read again, nor is it a view.
        if ($center !== null && $request->header('X-Inertia-Partial-Component') === 'attendance/report' && $request->header('X-Inertia-Partial-Data') === 'pdf') {
            return Inertia::render('attendance/report', ['pdf' => self::pdf($request, $center, $from, $to)]);
        }

        $page = $pages->show($request->tenantSlug(), $center, $from, $to, $request->string('q')->trim()->limit(100, '')->toString(), $onlyDownload ? $request->days() : null, $request->show());

        // Any page, search or filter is the view; turning the pages of the same report or filtering it soon after is not a new one.
        if ($center !== null && ! $onlyDownload && Cache::add("attendance.report_viewed:{$request->user()?->id}:{$center->id}:{$from->toDateString()}:{$to->toDateString()}", true, now()->addMinutes(self::VIEW_MINUTES))) {
            $audit->handle('view', $center->id, $from, $to, $pages->days($page));
        }

        return Inertia::render('attendance/report', [...$page, 'pdf' => $center === null ? null : self::pdf($request, $center, $from, $to)]);
    }

    /**
     * The sheet to print or save as PDF: the whole period, everyone or one person, laid out to be read on paper. Taking it
     * goes to the audit trail like the CSV, and the entry gives the sheet its folio. Only for a period that fits on screen;
     * a longer one is the CSV's.
     */
    public function print(ReportRequest $request, BuildAuthorityReport $report, AuditReport $audit): View
    {
        $center = PanelScope::center($this->workCenters, $request->centerId()) ?? abort(404);
        abort_if($request->onlyDownload(), 422, 'Ese periodo es demasiado largo para imprimirlo: descarga el CSV.');
        $from = $request->from();
        $to = $request->to();
        $zone = $this->timezones->forCenter($center->id);
        $ids = $report->people($center->id, $from, $to);
        $person = $request->person();

        if ($person !== null) {
            $ids = in_array($person, $ids, true) ? [$person] : abort(404);
        }

        // For the authority: each person with their CURP (Disposiciones de la STPS, Cuarta III).
        $rows = $report->rowsOf($ids, $center->id, $from, $to, identified: true)->values()->all();
        $employer = $this->workCenters->profile($center->id) ?? abort(404);
        $markIds = array_merge([], ...array_map(fn (AuthorityRow $row): array => array_column($row->marks, 'id'), $rows));
        $sheet = PrintableReport::of($rows, $report->markKinds($markIds));
        abort_if($person !== null && $sheet['people'] === [], 404);
        $entry = $audit->handle('print', $center->id, $from, $to, employeeId: $person);

        return view('attendance.report-print', [
            // White label: the sheet carries the company's logo and accent; Humetría stays as the seal at the foot.
            'brand' => $this->branding->current(),
            'company' => $this->companies->current()->tradeName,
            'center' => $center->name,
            'employer' => $employer,
            'registration' => AuthorityPdf::registration($employer->employerRegistration),
            'period' => PrintableReport::period($from, $to),
            'timezone' => $this->timezones->label($zone),
            'generatedAt' => CarbonImmutable::now($zone)->format('d/m/Y H:i'),
            'generatedBy' => $request->user()?->name,
            'folio' => $folio = PrintedDocument::folio('AST', $entry->id, CarbonImmutable::now($zone)),
            // Printed at the head of every sheet from a CSS string.
            'running' => PrintedDocument::cssText($this->companies->current()->tradeName.' · '.$center->name.' · '.$folio),
            'individual' => $person !== null,
            'report' => $sheet,
        ]);
    }

    /**
     * The last PDF this person asked for this center and period (Séptima V), polled by the page while it is prepared; none
     * for a period too long for it.
     *
     * @return array{status: string, folio: string|null, pages: int|null, expiresAt: string|null, downloadUrl: string|null}|null
     */
    private static function pdf(ReportRequest $request, WorkCenterSummary $center, CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        return $request->onlyDownload() ? null : ReportPdfs::state($request->tenantSlug(), ($request->user() ?? abort(401))->id, $center->id, $from, $to);
    }

    /** The CSV, streamed row by row: never held whole in memory, never cached. */
    public function export(ReportRequest $request, BuildAuthorityReport $report, AuditReport $audit): StreamedResponse
    {
        return $this->download($request, $report, $audit, 'csv');
    }

    /** The same rows as a JSON file another system loads (Disposiciones de la STPS, Séptima V), streamed entry by entry. */
    public function json(ReportRequest $request, BuildAuthorityReport $report, AuditReport $audit): StreamedResponse
    {
        return $this->download($request, $report, $audit, 'json');
    }

    /**
     * @param  'csv'|'json'  $format
     */
    private function download(ReportRequest $request, BuildAuthorityReport $report, AuditReport $audit, string $format): StreamedResponse
    {
        $center = PanelScope::center($this->workCenters, $request->centerId()) ?? abort(404);
        $employer = $this->workCenters->profile($center->id) ?? abort(404);
        $from = $request->from();
        $to = $request->to();
        $slug = Str::slug($center->name) ?: 'centro';

        // Audited before the first row, so a download cut off halfway is on the trail; the rows go to the log at the end. A
        // client that leaves does not stop the stream midway, nor does the time limit.
        return response()->streamDownload(function () use ($report, $audit, $center, $employer, $from, $to, $format): void {
            ignore_user_abort(true);
            set_time_limit(0);
            $audit->handle('export', $center->id, $from, $to, format: $format);
            $out = fopen('php://output', 'wb');

            if ($out !== false) {
                $days = $report->handle($center->id, $from, $to);
                $rows = $format === 'json' ? AuthorityJson::write($days, $out, $employer, $from, $to) : AuthorityCsv::write($days, $out, $employer);
                fclose($out);
                $audit->completed($center->id, $from, $to, $rows, $format);
            }
        }, "registro-jornada-{$slug}-{$from->toDateString()}-{$to->toDateString()}.{$format}", [
            'Content-Type' => $format === 'json' ? 'application/json; charset=UTF-8' : 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
