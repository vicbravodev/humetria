<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Enums;

/** Where the PDF of the report for the authority stands: being prepared in the background, ready to download, or failed. */
enum ReportPdfStatus: string
{
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Failed = 'failed';
}
