<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Organization\Contracts\Placements;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Tenancy\Contracts\Timezones;
use Carbon\CarbonImmutable;

/**
 * Where a mark added at an instant belongs, as AddMarkDirectly decides it for a local time: the center the person had that
 * day, not the one they have now. A mark that closes a day goes to the center and zone where that day started; one with
 * nothing to close, to the center of the marks around it when they agree, then to where Organization says they worked,
 * and last to today's center, in its zone. One that closes a day started on a visit to a center enabled for the person is of
 * that visit too (criterio 5.4).
 */
final readonly class DayPlace
{
    public function __construct(private Placements $placements, private Timezones $timezones) {}

    /** @return array{0: string, 1: string, 2: string|null} the work center's id, the zone the mark is read in and the center it visits */
    public function of(RosterEntry $person, MarkType $type, CarbonImmutable $at): array
    {
        $start = $type === MarkType::Start ? null
            : EffectiveMarks::of($person->id)->where('type', MarkType::Start)->where('marked_at', '<=', $at->utc())->latest('marked_at')->first(['work_center_id', 'timezone', 'visit_center_id']);

        if ($start !== null) {
            return [$start->work_center_id, $start->timezone, $start->visit_center_id];
        }

        $previous = EffectiveMarks::of($person->id)->where('marked_at', '<=', $at->utc())->latest('marked_at')->first(['work_center_id'])?->work_center_id;
        $next = EffectiveMarks::of($person->id)->where('marked_at', '>', $at->utc())->oldest('marked_at')->first(['work_center_id'])?->work_center_id;
        $center = $previous !== null && $previous === $next ? $previous : ($this->placements->centerOn($person->id, $at) ?? $person->workCenterId);

        return [$center, $this->timezones->forCenter($center), null];
    }
}
