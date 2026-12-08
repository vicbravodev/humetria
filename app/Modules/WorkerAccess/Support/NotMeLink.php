<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Support;

use App\Modules\Tenancy\Data\CompanySummary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\URL;

/** The address of «No fui yo» in the notice of a new key: signed, good for 30 days, it only lets that key be revoked. */
final class NotMeLink
{
    public static function for(CompanySummary $company, string $keyId): string
    {
        return rtrim(config()->string('app.url'), '/').URL::temporarySignedRoute('worker.not-me.show', CarbonImmutable::now()->addDays(30), ['tenant' => $company->slug, 'credential' => $keyId], absolute: false);
    }
}
