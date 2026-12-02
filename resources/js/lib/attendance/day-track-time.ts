import type { TrackDay, TrackWindow } from '@/lib/attendance/day-track-types';

const HOUR = 60;
const DAY = 24 * HOUR;
const TICK_EVERY = 2 * HOUR;
const MIN_SPAN = 10 * HOUR;

const pad = (value: number): string => String(value).padStart(2, '0');

/** «09:05», and «01:30 +1» after midnight. */
export const clock = (minutes: number): string =>
    `${pad(Math.floor(minutes / HOUR) % 24)}:${pad(minutes % HOUR)}${minutes >= DAY ? ' +1' : ''}`;

/** «8 h 05 min». */
export const duration = (minutes: number): string => {
    const whole = Math.round(minutes);

    return `${Math.floor(whole / HOUR)} h ${pad(whole % HOUR)} min`;
};

/** The whole hours around every mark and scheduled start of the block, at least ten hours wide. */
export function trackWindow(days: readonly TrackDay[]): TrackWindow {
    const points = days.flatMap((day) => [
        ...day.marks.map((mark) => mark.at),
        ...(day.scheduledStart === null ? [] : [day.scheduledStart]),
    ]);
    const lowest = points.length === 0 ? 8 * HOUR : Math.min(...points);
    const highest = points.length === 0 ? 17 * HOUR : Math.max(...points);
    const from = Math.floor((lowest - HOUR) / HOUR) * HOUR;
    const to = Math.max(
        Math.ceil((highest + HOUR) / HOUR) * HOUR,
        from + MIN_SPAN,
    );

    return { from, to };
}

export const percentIn = (minutes: number, window: TrackWindow): number =>
    ((minutes - window.from) / (window.to - window.from)) * 100;

/** A tick every two hours, as a percentage of the window. */
export function trackTicks(
    window: TrackWindow,
): { percent: number; label: string }[] {
    const ticks: { percent: number; label: string }[] = [];

    for (let at = window.from; at <= window.to; at += TICK_EVERY) {
        ticks.push({
            percent: percentIn(at, window),
            label: `${pad(Math.floor(at / HOUR) % 24)}:00`,
        });
    }

    return ticks;
}
