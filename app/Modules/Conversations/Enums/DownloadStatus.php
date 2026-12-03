<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Enums;

/** Where the file of an inbound message stands: waiting for its job, on our disk, or lost after its retries. */
enum DownloadStatus: string
{
    case Pending = 'pending';
    case Downloaded = 'downloaded';
    case Failed = 'failed';
}
