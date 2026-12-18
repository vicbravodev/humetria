<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Modules\Attendance\Enums\ReportPdfStatus;
use App\Modules\Attendance\Jobs\PrepareReportPdf;
use App\Modules\Attendance\Models\ReportPdf;
use App\Modules\Attendance\Support\ReportPdfs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Asks for the PDF of the report for the authority of one center and a period (Disposiciones de la STPS, Séptima V): a
 * center of hundreds of people does not fit in a request, so it is prepared in the background (PrepareReportPdf). Asking
 * again while the same one is being prepared queues nothing more. The log carries the center and the period, never a person.
 */
final readonly class RequestReportPdf
{
    public function handle(string $tenantId, string $workCenterId, CarbonImmutable $from, CarbonImmutable $to, int $userId): ReportPdf
    {
        $preparing = ReportPdfs::of($userId, $workCenterId, $from, $to)->where('status', ReportPdfStatus::Preparing)->first();

        if ($preparing !== null) {
            return $preparing;
        }

        $pdf = ReportPdf::query()->create([
            'tenant_id' => $tenantId,
            'work_center_id' => $workCenterId,
            'requested_by' => $userId,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'status' => ReportPdfStatus::Preparing,
        ]);
        PrepareReportPdf::dispatch($tenantId, $pdf->id);
        Log::info('attendance.report_pdf_requested', ['pdf_id' => $pdf->id, 'work_center_id' => $workCenterId, 'from' => $from->toDateString(), 'to' => $to->toDateString()]);

        return $pdf;
    }
}
