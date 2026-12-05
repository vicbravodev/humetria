import { recordMarks, type Verdict } from '@/lib/attendance/correction-day';
import {
    trackWindow,
    type TrackDay,
    type TrackMark,
    type TrackWindow,
} from '@/lib/attendance/day-track';
import { markName } from '@/lib/attendance/next-step';
import type { CorrectionDetail } from '@/types';

const dayOf = (marks: TrackMark[]): TrackDay => ({
    marks,
    scheduledStart: null,
    tolerance: 0,
    overtimeMinutes: 0,
    overTwelve: false,
    open: null,
});

/**
 * The day in the record and as what is chosen would leave it, on one window so the two rows compare by eye: a mark moved is
 * drawn corrected (the diamond) in its new place, one added dashed. Nothing after when it would not stay in order.
 */
export function correctionTrack(
    detail: CorrectionDetail,
    verdict: Verdict,
): { before: TrackDay; after: TrackDay | null; window: TrackWindow } {
    const before = dayOf(
        recordMarks(detail).map((mark) => ({
            at: mark.at,
            type: mark.type,
            label: markName(mark.type),
            kind: 'online',
        })),
    );
    const after =
        verdict.problem === null
            ? dayOf(
                  verdict.points.map((mark) => ({
                      at: mark.at,
                      type: mark.type,
                      label: markName(mark.type),
                      kind:
                          mark.itemId === null
                              ? 'online'
                              : mark.moved
                                ? 'correction'
                                : 'asked',
                  })),
              )
            : null;

    return {
        before,
        after,
        window: trackWindow(after === null ? [before] : [before, after]),
    };
}
