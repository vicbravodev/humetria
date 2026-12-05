/**
 * The rule of a day's marks as a correction reads them, for what the screens say before sending: the mirror of the server's
 * MarkSequence (with `correcting`) and WorkedDay. The server decides; this only says it first. It sees one day's marks: what
 * the neighbouring days forbid, only the server knows.
 */

/** A mark of a day: its type and its minutes from the day's midnight, past 1440 on the next day. */
export type DayPoint = { type: string; at: number };

/** A day open this long lost its end (config `attendance.punch.forgotten_end_hours`). */
const FORGOTTEN_END = 16 * 60;

const AFTER: Record<string, readonly string[]> = {
    start: ['break_start', 'end'],
    break_start: ['break_end', 'end'],
    break_end: ['break_start', 'end'],
    end: ['start'],
};

/** The place of the first mark, in order of time, that does not follow the ones before it; null when they all do. */
export function misfitIndex(points: readonly DayPoint[]): number | null {
    let last = 'end';
    let openedAt = 0;

    for (const [place, point] of points.entries()) {
        const forgotten =
            last !== 'end' && point.at - openedAt >= FORGOTTEN_END;
        const follows =
            (AFTER[last] ?? []).includes(point.type) ||
            (forgotten && point.type === 'start');

        if (!follows) {
            return place;
        }

        last = point.type;
        openedAt = point.type === 'start' ? point.at : openedAt;
    }

    return null;
}

/** The minutes worked: between the marks of an open stretch, breaks left out; a stretch a new start follows counts nothing. */
export function workedMinutes(points: readonly DayPoint[]): number {
    return points.reduce((total, point, place) => {
        const before = points[place - 1];
        const working =
            before !== undefined &&
            (before.type === 'start' || before.type === 'break_end') &&
            point.type !== 'start';

        return working ? total + point.at - before.at : total;
    }, 0);
}

/** From the first start to the last mark when it is an end; null for a day that lacks one of them. */
export function daySpan(
    points: readonly DayPoint[],
): { from: number; to: number } | null {
    const start = points.find((point) => point.type === 'start');
    const last = points.at(-1);

    return start === undefined || last?.type !== 'end'
        ? null
        : { from: start.at, to: last.at };
}
