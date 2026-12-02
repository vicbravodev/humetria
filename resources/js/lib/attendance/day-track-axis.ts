import { trackTicks } from '@/lib/attendance/day-track-time';
import type { TrackWindow } from '@/lib/attendance/day-track-types';

/** The width of «00:00» in `text-sm` with tabular figures, rounded up. */
export const AXIS_LABEL_WIDTH = 44;

/** The least air between two labels. */
const GAP = 8;

export type AxisLabel = {
    percent: number;
    label: string;
    /** `start` and `end` keep a label at the edge of the axis whole inside it. */
    align: 'start' | 'center' | 'end';
};

function placed(
    ticks: { percent: number; label: string }[],
    width: number,
): (AxisLabel & { left: number; right: number })[] {
    return ticks.map((tick) => {
        const x = (tick.percent / 100) * width;
        const half = AXIS_LABEL_WIDTH / 2;
        const align: AxisLabel['align'] =
            x < half ? 'start' : x > width - half ? 'end' : 'center';
        const left =
            align === 'start' ? x : align === 'end' ? x - 2 * half : x - half;

        return { ...tick, align, left, right: left + AXIS_LABEL_WIDTH };
    });
}

const apart = (labels: { left: number; right: number }[]): boolean =>
    labels.every((label, index) => {
        const next = labels[index + 1];

        return next === undefined || next.left - label.right >= GAP;
    });

/**
 * The hours the axis above a block of DayTrack rows labels at `width` px: every two hours when they fit, else every
 * four, six… so no two labels ever touch, whatever the width of the column or the length of the window. The grid lines
 * stay every two hours; only their labels thin out.
 */
export function axisLabels(window: TrackWindow, width: number): AxisLabel[] {
    if (width < AXIS_LABEL_WIDTH) {
        return [];
    }

    const ticks = trackTicks(window);

    for (let every = 1; every < ticks.length; every++) {
        const labels = placed(
            ticks.filter((_, index) => index % every === 0),
            width,
        );

        if (apart(labels)) {
            return labels.map(({ percent, label, align }) => ({
                percent,
                label,
                align,
            }));
        }
    }

    return placed(ticks.slice(0, 1), width).map(({ percent, label }) => ({
        percent,
        label,
        align: 'start',
    }));
}
