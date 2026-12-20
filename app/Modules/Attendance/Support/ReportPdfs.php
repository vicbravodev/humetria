<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\ReportPdfStatus;
use App\Modules\Attendance\Models\ReportPdf;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

/**
 * The PDFs of the report for the authority: their private disk (`filesystems.attendance_report_files`, never a public URL)
 * and the state the report page shows of the last one a person asked for a center and a period.
 */
final class ReportPdfs
{
    public static function disk(): FilesystemAdapter
    {
        return Storage::disk(config()->string('filesystems.attendance_report_files'));
    }

    /** Where a PDF's file is kept: a folder per company, named by the PDF's id. */
    public static function path(ReportPdf $pdf): string
    {
        return "attendance-reports/{$pdf->tenant_id}/{$pdf->id}.pdf";
    }

    /**
     * The PDFs of this person, center and period that still count: being prepared, failed, or ready and not expired.
     *
     * @return Builder<ReportPdf>
     */
    public static function of(int $userId, string $workCenterId, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return ReportPdf::query()
            ->where('requested_by', $userId)
            ->where('work_center_id', $workCenterId)
            ->whereDate('from', $from->toDateString())
            ->whereDate('to', $to->toDateString())
            ->where(fn (QueryBuilder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * What the report page shows of the last PDF this person asked for this center and period; null with none.
     *
     * @return array{status: string, folio: string|null, pages: int|null, expiresAt: string|null, downloadUrl: string|null}|null
     */
    public static function state(string $slug, int $userId, string $workCenterId, CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        $pdf = self::of($userId, $workCenterId, $from, $to)->latest()->orderByDesc('id')->first();

        return $pdf === null ? null : [
            'status' => $pdf->status->value,
            'folio' => $pdf->folio,
            'pages' => $pdf->pages,
            'expiresAt' => $pdf->expires_at?->toIso8601String(),
            'downloadUrl' => $pdf->status === ReportPdfStatus::Ready ? route('tenant.attendance.report.pdf.download', [$slug, $pdf->id]) : null,
        ];
    }
}
