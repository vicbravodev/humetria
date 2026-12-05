/**
 * The hours written above and below the marks of a tall DayTrack row at `width` px: each in the lane (top, bottom) where it
 * fits, never touching the one before it; marks too close to tell apart, or that fit in neither lane, are said as one,
 * «00:36 – 00:43 · 4 marcas». Each mark keeps its dot and its tooltip, and the table under the row lists them.
 */

type Mark = { percent: number; time: string; label: string };

export type DayLabel = {
    left: number;
    width: number;
    lane: 0 | 1;
    time: string;
    label: string;
};

/** Marks nearer than this share their dot's room: they are never labelled apart. */
const SAME_SPOT = 12;
/** The least air between two labels of a lane. */
const GAP = 8;
const CHARACTER = 7.2;
const LEAST_WIDTH = 48;
const GROUP_WIDTH = 128;

function grouped(marks: readonly Mark[], width: number): Mark[][] {
    const groups: Mark[][] = [];

    for (const mark of marks) {
        const last = groups.at(-1);
        const previous = last?.at(-1);

        if (
            last !== undefined &&
            previous !== undefined &&
            ((mark.percent - previous.percent) / 100) * width < SAME_SPOT
        ) {
            last.push(mark);
        } else {
            groups.push([mark]);
        }
    }

    return groups;
}

function labelOf(
    group: readonly Mark[],
    width: number,
): Omit<DayLabel, 'lane'> {
    const first = group[0];
    const last = group.at(-1);

    if (first === undefined || last === undefined) {
        return { left: 0, width: 0, time: '', label: '' };
    }

    const one = group.length === 1;
    const own = one
        ? Math.max(LEAST_WIDTH, first.label.length * CHARACTER)
        : GROUP_WIDTH;
    const center = ((first.percent + last.percent) / 200) * width;

    return {
        left: Math.max(0, Math.min(center - own / 2, width - own)),
        width: own,
        time: one ? first.time : `${first.time} – ${last.time}`,
        label: one ? first.label : `${group.length} marcas`,
    };
}

/** The labels placed in order, alternating lanes; the index of the first one that fits in neither, or null. */
function placed(
    groups: readonly Mark[][],
    width: number,
): { labels: DayLabel[]; failed: number | null } {
    const free: [number, number] = [-Infinity, -Infinity];
    const labels: DayLabel[] = [];

    for (const [index, group] of groups.entries()) {
        const label = labelOf(group, width);
        const before = labels.at(-1);
        const turn: 0 | 1 = before?.lane === 0 ? 1 : 0;
        const other: 0 | 1 = turn === 0 ? 1 : 0;
        const lane = [turn, other].find((at) => free[at] + GAP <= label.left);

        if (lane === undefined) {
            return { labels, failed: index };
        }

        free[lane] = label.left + label.width;
        labels.push({ ...label, lane });
    }

    return { labels, failed: null };
}

/** `marks` in order of time; none until the row is measured. */
export function dayLabels(marks: readonly Mark[], width: number): DayLabel[] {
    if (width <= 0) {
        return [];
    }

    let groups = grouped(marks, width);

    for (;;) {
        const { labels, failed } = placed(groups, width);

        // The first label always fits, so the one that failed has one before it to join.
        if (failed === null || failed === 0) {
            return labels;
        }

        groups = [
            ...groups.slice(0, failed - 1),
            groups.slice(failed - 1, failed + 1).flat(),
            ...groups.slice(failed + 1),
        ];
    }
}
