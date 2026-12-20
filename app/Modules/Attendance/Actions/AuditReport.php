<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Models\AuditEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Who saw or took the report for the authority (criterio 6.1, a sensitive action): to the audit trail and the log as
 * `attendance.report_exported`, with the center's id, the period, the rows and how (`view` on the page, `export` as CSV, JSON or the PDF with its folio, `print` as the sheet).
 * Never a name, a search, a reason or a position. The page is written whatever page, search or filter opens it, once per
 * person, center and period every 30 minutes (ReportController): turning its pages or filtering it writes nothing more. A
 * download is written before its first row and its row count logged at its end.
 */
final readonly class AuditReport
{
    public function __construct(private RecordAudit $audit) {}

    /**
     * A view of the page, with the person-days it counts; or a download, written before its first row (`$rows` null) so a
     * download cut off halfway is still on the trail. How many rows went out is only known at its end, so it goes to the
     * log then (completed()), not to a second audit entry.
     *
     * @param  'view'|'export'|'print'  $action
     * @param  'csv'|'json'|'pdf'  $format  the file of a download
     * @param  string|null  $folio  the folio of a PDF prepared in the background, which the download hands out
     */
    public function handle(string $action, string $workCenterId, CarbonImmutable $from, CarbonImmutable $to, ?int $rows = null, ?string $employeeId = null, string $format = 'csv', ?string $folio = null): AuditEntry
    {
        $person = $employeeId === null ? [] : ['employee_id' => $employeeId];

        return $this->record($action === 'view'
            ? [...self::ids('view', $workCenterId, $from, $to), 'rows' => $rows ?? 0, 'format' => 'page']
            : [...self::ids($action, $workCenterId, $from, $to), ...$person, 'format' => $action === 'print' ? 'print' : $format, ...($folio === null ? [] : ['folio' => $folio])]);
    }

    /**
     * The download's end: the same ids with the rows that went out.
     *
     * @param  'csv'|'json'|'pdf'  $format
     */
    public function completed(string $workCenterId, CarbonImmutable $from, CarbonImmutable $to, int $rows, string $format = 'csv'): void
    {
        Log::info('attendance.report_exported', [...self::ids('export', $workCenterId, $from, $to), 'format' => $format, 'rows' => $rows, 'completed' => true]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function record(array $metadata): AuditEntry
    {
        Log::info('attendance.report_exported', $metadata);

        return $this->audit->handle('attendance.report_exported', metadata: $metadata);
    }

    /**
     * @return array{action: string, work_center_id: string, from: string, to: string}
     */
    private static function ids(string $action, string $workCenterId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return ['action' => $action, 'work_center_id' => $workCenterId, 'from' => $from->toDateString(), 'to' => $to->toDateString()];
    }
}
