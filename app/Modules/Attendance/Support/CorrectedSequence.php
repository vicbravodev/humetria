<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Data\CorrectionChange;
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
        return self::check($employeeId, [new CorrectionChange($original?->id, $type, $at)], $original === null ? [] : [$original]) === null;
    }

    /**
     * The first mark that would not follow the one before it once all the changes are made at once; null when the record
     * stays in order.
     *
     * @param  non-empty-list<CorrectionChange>  $changes
     * @return array{type: MarkType, at: CarbonImmutable, previousType: MarkType|null, previousAt: CarbonImmutable|null}|null
     */
    public static function misfit(string $employeeId, array $changes): ?array
    {
        $ids = array_values(array_filter(array_map(fn (CorrectionChange $change): ?string => $change->markId, $changes)));
        $originals = $ids === [] ? [] : array_values(AttendanceMark::query()->where('employee_id', $employeeId)->whereIn('id', $ids)->get(['id', 'marked_at'])->all());

        return self::check($employeeId, $changes, $originals);
    }

    /**
     * @param  non-empty-list<CorrectionChange>  $changes
     * @param  list<AttendanceMark>  $originals  the marks the changes move
     * @return array{type: MarkType, at: CarbonImmutable, previousType: MarkType|null, previousAt: CarbonImmutable|null}|null
     */
    private static function check(string $employeeId, array $changes, array $originals): ?array
    {
        $times = [
            ...array_map(fn (CorrectionChange $change): CarbonImmutable => $change->at, $changes),
            ...array_values(array_filter(array_map(fn (AttendanceMark $mark): ?CarbonImmutable => $mark->marked_at, $originals))),
        ];
        $from = min($times)->utc();
        $to = max($times)->utc();
        $ids = array_map(fn (AttendanceMark $mark): string => $mark->id, $originals);
        $others = fn (): Builder => EffectiveMarks::of($employeeId)->when($ids !== [], fn (Builder $query) => $query->whereKeyNot($ids));
        $before = $others()->where('type', MarkType::Start)->where('marked_at', '<=', $from)->latest('marked_at')->first(['marked_at'])?->marked_at;
        $after = $others()->where('type', MarkType::Start)->where('marked_at', '>', $to)->oldest('marked_at')->first(['marked_at'])?->marked_at;

        $sequence = array_values($others()
            ->when($before, fn (Builder $query, CarbonImmutable $start) => $query->where('marked_at', '>=', $start->utc()))
            ->when($after, fn (Builder $query, CarbonImmutable $start) => $query->where('marked_at', '<=', $start->utc()))
            ->orderBy('marked_at')
            ->get(['type', 'marked_at'])
            ->map(fn (AttendanceMark $mark): array => [$mark->type, $mark->marked_at ?? throw new LogicException('An effective mark has no time.')])
            ->all());
        $sequence = [...$sequence, ...array_map(fn (CorrectionChange $change): array => [$change->type, $change->at], $changes)];
        // Stable: at the same instant the record's own mark goes first.
        usort($sequence, fn (array $a, array $b): int => $a[1] <=> $b[1]);

        $place = MarkSequence::misfit($sequence, correcting: true);

        if ($place === null) {
            return null;
        }

        $previous = $sequence[$place - 1] ?? null;

        return ['type' => $sequence[$place][0], 'at' => $sequence[$place][1], 'previousType' => $previous[0] ?? null, 'previousAt' => $previous[1] ?? null];
    }
}
