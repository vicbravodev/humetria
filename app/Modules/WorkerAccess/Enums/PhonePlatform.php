<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Enums;

enum PhonePlatform: string
{
    case Ios = 'ios';
    case Android = 'android';
}
