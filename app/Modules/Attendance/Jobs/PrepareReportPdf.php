<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Jobs;

use App\Models\User;
use App\Modules\Attendance\Actions\BuildAuthorityReport;
use App\Modules\Attendance\Data\AuthorityRow;
use App\Modules\Attendance\Enums\ReportPdfStatus;
use App\Modules\Attendance\Models\ReportPdf;
use App\Modules\Attendance\Notifications\ReportPdfReady;
use App\Modules\Attendance\Support\AuthorityJson;
use App\Modules\Attendance\Support\AuthorityPdf;
use App\Modules\Attendance\Support\ReportPdfs;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterProfile;
use App\Support\PrintedDocument;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Prepares the PDF of the report for the authority someone asked for (RequestReportPdf): reads the report of the center and
 * the period with each person's CURP, takes the digest of its data (the sha256 of the same report as JSON), lays it out
 * (AuthorityPdf), keeps the file for 24 hours on its private disk and emails whoever asked. Only ids travel in the job; a
 * PDF no longer being prepared is left alone. Safe to retry: the file is written whole and the row changes once.
 */
final class PrepareReportPdf implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    /** Seconds: a center of hundreds of people over 93 days; below its supervisor's 330 and redis-long's retry_after. */
    public int $timeout = 300; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public bool $failOnTimeout = true; // @pest-mutate-ignore: TrueToFalse

    /** How long a ready PDF can be downloaded. */
    private const int KEPT_HOURS = 24;

    public function __construct(public readonly string $tenantId, public readonly string $pdfId)
    {
        // Its own connection and queue: redis' retry_after (90 s) would hand a long PDF to a second worker.
        $this->onConnection('redis-long')->onQueue('reports');
    }

    public function handle(Companies $companies, WorkCenters $workCenters, Timezones $timezones, BuildAuthorityReport $report): void
    {
        $company = $companies->enter($this->tenantId);
        $pdf = ReportPdf::query()->find($this->pdfId);

        if ($pdf?->status !== ReportPdfStatus::Preparing) {
            return;
        }

        $employer = $workCenters->profile($pdf->work_center_id) ?? throw new RuntimeException('The center of the PDF is gone.');
        $rows = array_values($report->handle($pdf->work_center_id, $pdf->from, $pdf->to)->all());
        $zone = $timezones->forCenter($pdf->work_center_id);
        $now = CarbonImmutable::now($zone);
        $user = User::query()->find($pdf->requested_by);
        $folio = PrintedDocument::folio('AST', $pdf->id, $now);
        $file = AuthorityPdf::render([['employer' => $employer, 'rows' => $rows]], $pdf->from, $pdf->to, [
            'folio' => $folio,
            'generatedAt' => $now->format('d/m/Y H:i'),
            'generatedBy' => $user?->name,
            'timezone' => $timezones->label($zone),
            'digest' => $digest = self::digest($rows, $employer, $pdf),
            'empty' => 'Nadie registró jornada en este centro en el periodo.',
        ]);
        $path = ReportPdfs::path($pdf);

        if (! ReportPdfs::disk()->put($path, $file['bytes'])) {
            throw new RuntimeException('The PDF could not be stored.');
        }

        $pdf->update(['status' => ReportPdfStatus::Ready, 'folio' => $folio, 'pages' => $file['pages'], 'digest' => $digest, 'path' => $path, 'expires_at' => now()->addHours(self::KEPT_HOURS)]);
        Log::info('attendance.report_pdf_prepared', ['pdf_id' => $pdf->id, 'pages' => $file['pages'], 'rows' => count($rows)]);
        $user?->notify(new ReportPdfReady($company, $employer->name, $folio, route('tenant.attendance.report', [$company->slug, 'center' => $pdf->work_center_id, 'from' => $pdf->from->toDateString(), 'to' => $pdf->to->toDateString()])));
    }

    /** Every try failed: the page offers to try again, and says the CSV and the JSON carry the same data. */
    public function failed(?Throwable $failure): void
    {
        ReportPdf::query()->withoutGlobalScopes()->whereKey($this->pdfId)->where('status', ReportPdfStatus::Preparing)->update(['status' => ReportPdfStatus::Failed]);
        Log::warning('attendance.report_pdf_failed', ['pdf_id' => $this->pdfId]);
    }

    /**
     * The sha256 of the same report downloaded as JSON.
     *
     * @param  list<AuthorityRow>  $rows
     */
    private static function digest(array $rows, WorkCenterProfile $employer, ReportPdf $pdf): string
    {
        $json = fopen('php://temp', 'w+b') ?: throw new RuntimeException('No memory for the digest.');
        AuthorityJson::write($rows, $json, $employer, $pdf->from, $pdf->to);
        rewind($json);
        $hash = hash_init('sha256');
        hash_update_stream($hash, $json);
        fclose($json);

        return hash_final($hash);
    }
}
