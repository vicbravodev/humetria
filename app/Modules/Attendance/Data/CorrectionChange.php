<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Data;

use App\Modules\Attendance\Enums\MarkType;
use Carbon\CarbonImmutable;

/** One change a person asks to their record: a mark of theirs that is wrong (`markId`, none for one they forgot), its type and the time proposed. */
final readonly class CorrectionChange
{
    public function __construct(
        public ?string $markId,
        public MarkType $type,
        public CarbonImmutable $at,
    ) {}
}
