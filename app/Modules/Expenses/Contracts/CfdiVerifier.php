<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Contracts;

use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Data\CfdiVerdict;

/** Asks the SAT whether a CFDI is still valid. Never throws for the SAT: when it cannot tell, the verdict is `unavailable`. */
interface CfdiVerifier
{
    public function verify(CfdiFacts $facts): CfdiVerdict;
}
