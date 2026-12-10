<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Enums;

/** Which push service delivers to the installed app: Apple's (APNs) on an iPhone, Google's (FCM) on Android. */
enum AppPlatform: string
{
    case Ios = 'ios';
    case Android = 'android';
}
