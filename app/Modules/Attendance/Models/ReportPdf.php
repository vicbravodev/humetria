<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Attendance\Enums\ReportPdfStatus;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\ReportPdfFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The PDF of the report for the authority of one center and a period (Disposiciones de la STPS, Séptima V), prepared in
 * the background for whoever asked. Ready, its file is kept for 24 hours with its folio, its pages and the digest of its
 * data (the sha256 of the same report as JSON); then the hourly purge deletes the file and the row.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $work_center_id
 * @property int $requested_by
 * @property CarbonImmutable $from
 * @property CarbonImmutable $to
 * @property ReportPdfStatus $status
 * @property string|null $folio
 * @property int|null $pages
 * @property string|null $digest
 * @property string|null $path
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'work_center_id', 'requested_by', 'from', 'to', 'status', 'folio', 'pages', 'digest', 'path', 'expires_at'])]
#[Table('attendance_report_pdfs')]
#[UseFactory(ReportPdfFactory::class)]
final class ReportPdf extends Model
{
    /** @use HasFactory<ReportPdfFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['from' => 'immutable_date', 'to' => 'immutable_date', 'status' => ReportPdfStatus::class, 'expires_at' => 'immutable_datetime'];
    }
}
