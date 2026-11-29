<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Data;

/** What the SAT said of a CFDI: valid, cancelled, unknown to it, or nothing it could tell (`unavailable`). */
final readonly class CfdiVerdict
{
    /** @param  'valid'|'cancelled'|'not_found'|'unavailable'  $state */
    public function __construct(public string $state) {}
}
