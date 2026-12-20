<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Modules\Attendance\Enums\ReportPdfStatus;
use App\Modules\Attendance\Models\ReportPdf;
use App\Modules\Attendance\Support\ReportPdfs;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Log;

/**
 * The hourly pass: the PDFs of the report for the authority whose 24 hours ended lose their file and their row, of every
 * company; so do those that failed or were never finished a day after they were asked for. Running it again changes nothing.
 */
final readonly class PurgeReportPdfs
{
    /** @return int how many PDFs were deleted */
    public function handle(): int
    {
        $purged = 0;

        ReportPdf::query()->withoutGlobalScopes()
            ->where(fn (QueryBuilder $query) => $query
                ->where('expires_at', '<=', now())
                ->orWhere(fn (QueryBuilder $stale) => $stale->where('status', '!=', ReportPdfStatus::Ready->value)->where('created_at', '<=', now()->subDay())))
            ->orderBy('id')
            ->each(function (ReportPdf $pdf) use (&$purged): void {
                // The file first: a row is never gone while its file stays.
                if ($pdf->path === null || ReportPdfs::disk()->delete($pdf->path) || ! ReportPdfs::disk()->exists($pdf->path)) {
                    $pdf->delete();
                    $purged++;
                }
            });

        Log::info('attendance.report_pdfs_purged', ['count' => $purged]);

        return $purged;
    }
}
