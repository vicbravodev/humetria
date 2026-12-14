<?php

declare(strict_types=1);

namespace App\Modules\Organization\Enums;

/**
 * What a request may repeat, found when it arrives and never recomputed: `exists`, someone of the company has that email;
 * `possible`, someone has that mobile, or that very name in the same center; `repeated`, another request that waits has
 * that email or mobile.
 */
enum SignupMatch: string
{
    case Exists = 'exists';
    case Possible = 'possible';
    case Repeated = 'repeated';
}
