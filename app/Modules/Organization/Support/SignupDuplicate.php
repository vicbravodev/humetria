<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use App\Modules\Organization\Enums\SignupMatch;

/** What a request that arrives may repeat, and the employee it points to when it is one (never for a repeated request). */
final readonly class SignupDuplicate
{
    public function __construct(public ?SignupMatch $match = null, public ?string $employeeId = null) {}
}
