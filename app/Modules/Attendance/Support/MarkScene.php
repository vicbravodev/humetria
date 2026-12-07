<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Tenancy\Data\WorkCenterSummary;

/**
 * Where a person stands as they mark (MarkTaking::scene): whether the code they read is of their center (null: no code) and,
 * of their center, no longer counts; the other center of the company it is of (a trip), or the center enabled for them they
 * are visiting; and the zones of their own center.
 */
final readonly class MarkScene
{
    /** @param  array<array-key, AttendanceZone>  $zones */
    public function __construct(
        public ?bool $qrValid,
        public bool $qrExpired,
        public ?WorkCenterSummary $away,
        public ?string $visit,
        public array $zones,
    ) {}
}
