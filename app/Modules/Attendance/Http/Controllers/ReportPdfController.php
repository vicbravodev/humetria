<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\AuditReport;
use App\Modules\Attendance\Actions\RequestReportPdf;
use App\Modules\Attendance\Enums\ReportPdfStatus;
use App\Modules\Attendance\Http\Requests\ReportPdfRequest;
use App\Modules\Attendance\Http\Requests\ReportRequest;
use App\Modules\Attendance\Models\ReportPdf;
use App\Modules\Attendance\Support\PanelScope;
use App\Modules\Attendance\Support\ReportPdfs;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The PDF of the report for the authority (Disposiciones de la STPS, Séptima V): asked from the report page and prepared in
 * the background (a center of hundreds of people does not fit in a request), then downloaded within 24 hours by whoever
 * asked, each download to the audit trail with its folio. Owner and hr; a union gets a 404, as all of Asistencia.
 */
final readonly class ReportPdfController
{
    public function __construct(private WorkCenters $workCenters, private Companies $companies) {}

    /** Up to the days the screen shows (93): a longer period is the CSV's and the JSON's. */
    public function store(ReportRequest $request, RequestReportPdf $pdfs): RedirectResponse
    {
        $center = PanelScope::center($this->workCenters, $request->centerId()) ?? abort(404);
        abort_if($request->onlyDownload(), 422, 'Ese periodo es demasiado largo para el PDF: descarga el CSV o el JSON.');
        $from = $request->from();
        $to = $request->to();
        $pdfs->handle($this->companies->current()->id, $center->id, $from, $to, ($request->user() ?? abort(401))->id);

        return to_route('tenant.attendance.report', [$request->tenantSlug(), 'center' => $center->id, 'from' => $from->toDateString(), 'to' => $to->toDateString()]);
    }

    /** A ready PDF of whoever asked for it, not expired; anything else is a 404. */
    public function download(ReportPdfRequest $request, mixed $tenant, string $pdf, AuditReport $audit): StreamedResponse
    {
        $file = ReportPdf::query()
            ->whereKey(Str::isUuid($pdf) ? $pdf : null)
            ->where('requested_by', $request->user()?->id)
            ->where('status', ReportPdfStatus::Ready)
            ->where('expires_at', '>', now())
            ->first() ?? abort(404);
        $path = (string) $file->path;
        abort_unless(ReportPdfs::disk()->exists($path), 404);
        $center = $this->workCenters->profile($file->work_center_id);
        $slug = Str::slug($center === null ? '' : $center->name) ?: 'centro';
        $audit->handle('export', $file->work_center_id, $file->from, $file->to, format: 'pdf', folio: $file->folio);

        return ReportPdfs::disk()->download($path, "registro-jornada-{$slug}-{$file->from->toDateString()}-{$file->to->toDateString()}.pdf", [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
