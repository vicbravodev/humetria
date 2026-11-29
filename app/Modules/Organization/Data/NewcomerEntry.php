<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

use Carbon\CarbonImmutable;

/**
 * A person as Ingreso needs them: who, where they write to, their job and center (null while a union's roster has none),
 * the day they joined, whether they still work here and, for whoever left, the day they left. Their name is null only on a union's roster that never gave it.
 */
final readonly class NewcomerEntry
{
    public function __construct(
        public string $id,
        public ?string $name,
        public ?string $email,
        public ?string $jobTitle,
        public ?string $workCenterId,
        public ?CarbonImmutable $hiredOn,
        public bool $active,
        public ?CarbonImmutable $leftOn = null,
    ) {}
}
