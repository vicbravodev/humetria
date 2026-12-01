<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Models\AttendanceMark;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Whether a person's marks still follow one another (MarkSequence, each at its time) once a mark is moved, or one is added: an
 * end before its start, a start while another day is open or a break with no day are refused. Only the stretch the change
 * touches is read: from the last start before it (the original left out) to the first start after it, included, so that
 * a start added or moved must leave the day before it closed, or 16 hours behind (its end forgotten). What came before that start is taken as it is.
 */
final class CorrectedSequence
{
    /**
     * Whether voiding the mark breaks what was in order: the mark followed the one before it and the next followed the mark, but the
     * next does not follow the one before (an end voided with the next day already started, the start of a break with its end). A
     * start may always be voided: it is the first step to void a whole day, whose other marks then follow nothing and may go too.
     */
    public static function breaksWithout(AttendanceMark $mark): bool
    {
        $at = ($mark->marked_at ?? throw new LogicException("Mark [{$mark->id}] has no time."))->utc();
        $others = fn (): Builder => EffectiveMarks::of($mark->employee_id)->whereKeyNot($mark->id);
        $previous = $others()->where('marked_at', '<=', $at)->latest('marked_at')->first(['type'])?->type;
        $next = $others()->where('marked_at', '>', $at)->oldest('marked_at')->first(['type'])?->type;

        return $mark->type !== MarkType::Start && $next !== null
            && in_array($mark->type, MarkType::allowedAfter($previous), true)
            && in_array($next, MarkType::allowedAfter($mark->type), true)
            && ! in_array($next, MarkType::allowedAfter($previous), true);
    }

    public static function follows(string $employeeId, ?AttendanceMark $original, MarkType $type, CarbonImmutable $at): bool
    {
        $was = $original->marked_at ?? $at;
        $from = $at->min($was)->utc();
        $to = $at->max($was)->utc();
        $others = fn (): Builder => EffectiveMarks::of($employeeId)->when($original, fn (Builder $query, AttendanceMark $mark) => $query->whereKeyNot($mark->id));
        $before = $others()->where('type', MarkType::Start)->where('marked_at', '<=', $from)->latest('marked_at')->first(['marked_at'])?->marked_at;
        $after = $others()->where('type', MarkType::Start)->where('marked_at', '>', $to)->oldest('marked_at')->first(['marked_at'])?->marked_at;

        $marks = $others()
            ->when($before, fn (Builder $query, CarbonImmutable $start) => $query->where('marked_at', '>=', $start->utc()))
            ->when($after, fn (Builder $query, CarbonImmutable $start) => $query->where('marked_at', '<=', $start->utc()))
            ->orderBy('marked_at')
            ->get(['type', 'marked_at']);

        $sequence = [];
        $placed = false;

        foreach ($marks as $mark) {
            $markedAt = $mark->marked_at ?? throw new LogicException('An effective mark has no time.');

            if (! $placed && $markedAt->greaterThan($at)) {
                $sequence[] = [$type, $at];
                $placed = true;
            }

            $sequence[] = [$mark->type, $markedAt];
        }

        if (! $placed) {
            $sequence[] = [$type, $at];
        }

        return MarkSequence::follows($sequence, correcting: true);
    }
}
