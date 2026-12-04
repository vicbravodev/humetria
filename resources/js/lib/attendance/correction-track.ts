import {
    trackWindow,
    type TrackDay,
    type TrackMark,
    type TrackWindow,
} from '@/lib/attendance/day-track';
import { markName } from '@/lib/attendance/next-step';
import type { CorrectionDetail, CorrectionMark } from '@/types';

const markOf = (mark: CorrectionMark, kind: TrackMark['kind']): TrackMark => {
    const [hours = 0, minutes = 0] = mark.time.split(':').map(Number);

    return {
        at: hours * 60 + minutes + (mark.nextDay ? 24 * 60 : 0),
        kind,
        label: markName(mark.type),
        type: mark.type,
    };
};

const dayOf = (marks: TrackMark[]): TrackDay => ({
    marks,
    scheduledStart: null,
    tolerance: 0,
    overtimeMinutes: 0,
    overTwelve: false,
    open: null,
});

/**
 * The day of a request before and after its mark, on one window so the two rows compare by eye. A changed hour
 * (`previousAt`, local «Y-m-d H:i») leaves the original out of the day after: the new hour takes its place, corrected.
 */
export function correctionTrack(
    day: NonNullable<CorrectionDetail['day']>,
    previousAt: string | null = null,
): {
    before: TrackDay;
    after: TrackDay;
    window: TrackWindow;
} {
    const previous = previousAt?.split(' ')[1];
    const kept = day.marks.filter(
        (mark) => mark.type !== day.asked.type || mark.time !== previous,
    );
    const before = dayOf(day.marks.map((mark) => markOf(mark, 'online')));
    const after = dayOf([
        ...kept.map((mark) => markOf(mark, 'online')),
        // A new mark is what would be added (dashed); a changed hour, a mark corrected by RH (the diamond).
        markOf(day.asked, previousAt === null ? 'asked' : 'correction'),
    ]);

    return { before, after, window: trackWindow([before, after]) };
}
