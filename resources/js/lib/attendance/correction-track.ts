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

/** The day of a request before and after its mark, on one window so the two rows compare by eye. */
export function correctionTrack(day: NonNullable<CorrectionDetail['day']>): {
    before: TrackDay;
    after: TrackDay;
    window: TrackWindow;
} {
    const marks = day.marks.map((mark) => markOf(mark, 'online'));
    const before = dayOf(marks);
    const after = dayOf([...marks, markOf(day.asked, 'asked')]);

    return { before, after, window: trackWindow([after]) };
}
