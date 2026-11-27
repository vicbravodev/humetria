<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Contracts\CfdiVerifier;
use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Data\CfdiVerdict;
use Illuminate\Support\Facades\Log;

/**
 * The verifier while EXPENSES_SAT_ENABLED is false: the SAT is never called, so it cannot tell. Nothing is queued for it
 * then; a check queued before the switch went off answers `unavailable` and tries again later.
 */
final class NullCfdiVerifier implements CfdiVerifier
{
    public function verify(CfdiFacts $facts): CfdiVerdict
    {
        Log::info('expenses.cfdi_check_skipped');

        return new CfdiVerdict('unavailable');
    }
}
