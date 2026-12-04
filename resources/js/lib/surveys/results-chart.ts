import type { SurveyQuestionResult } from '@/types';

/** The geometry of the charts of the results of a survey: where the axes of the priority matrix and of the trend go. */

export type Domain = [number, number];

/** A tenth, rounded first so 0.3 × 10 is 3 and not a hair above it. */
function tenths(value: number): number {
    return Number((value * 10).toFixed(6));
}

/**
 * The axes of «Qué atender primero»: the favorable share from 50 % (lower when a point or the average is) to 100 %, and the
 * weight from zero (lower when a weight is negative) to the widest weight, both by tenths.
 */
export function matrixDomain(
    points: { favorable: number; weight: number }[],
    average: number,
): { x: Domain; y: Domain } {
    const lowest = Math.min(average, ...points.map((p) => p.favorable));
    const weights = points.map((p) => p.weight);

    return {
        x: [Math.min(50, Math.floor(lowest / 10) * 10), 100],
        y: [
            Math.min(0, Math.floor(tenths(Math.min(...weights))) / 10),
            Math.max(0.1, Math.ceil(tenths(Math.max(...weights))) / 10),
        ],
    };
}

/** The vertical axis of the trend: a share from 0 to 100; an index from zero (or below) past its highest point and its goal. */
export function trendDomain(
    type: 'recommend' | 'scale' | 'matrix',
    values: number[],
    goal: number | null,
): Domain {
    if (type !== 'recommend') {
        return [0, 100];
    }
    const all = goal === null ? values : [...values, goal];
    const low = Math.min(0, ...all);
    const high = Math.max(0, ...all);

    return [
        low < 0 ? Math.floor((low - 1) / 10) * 10 : 0,
        Math.ceil((high + 1) / 10) * 10,
    ];
}

/** Where `value` of `domain` lands on `range` (which may run backwards, as an SVG's y does). */
export function project(value: number, domain: Domain, range: Domain): number {
    const [from, to] = domain;
    if (from === to) {
        return range[0];
    }

    return range[0] + ((value - from) / (to - from)) * (range[1] - range[0]);
}

/** Where the plot of the priority matrix sits in its 640 × 410 drawing. */
export const PLOT = { left: 60, right: 620, top: 20, bottom: 360 };

/**
 * How far inside that frame the points of the matrix go: a point at 100 % or at the widest weight stays off the frame, and
 * its name clear of the names of the quadrants, drawn in the top and bottom bands.
 */
export const PLOT_INSET = { x: 16, y: 44 };

/** The domain of the matrix and where a favorable share (across) and a weight (up) land in its drawing, inside the frame. */
export function matrixScales(
    points: { favorable: number; weight: number }[],
    average: number,
): {
    domain: { x: Domain; y: Domain };
    x: (favorable: number) => number;
    y: (weight: number) => number;
} {
    const domain = matrixDomain(points, average);
    const { left, right, top, bottom } = PLOT;

    return {
        domain,
        x: (favorable) =>
            project(favorable, domain.x, [
                left + PLOT_INSET.x,
                right - PLOT_INSET.x,
            ]),
        y: (weight) =>
            project(weight, domain.y, [
                bottom - PLOT_INSET.y,
                top + PLOT_INSET.y,
            ]),
    };
}

/** The line of a point's name in the matrix (its 17 px type), and the width of one of its letters, both in drawing units. */
const LABEL_LINE = 20;
const LABEL_CHAR = 9.4;

type PointLabel = {
    x: number;
    y: number;
    anchor: 'start' | 'end';
    text: string;
};

/** Where a name runs across the drawing, from its anchor. */
function across({ x, anchor, text }: PointLabel): [number, number] {
    const width = text.length * LABEL_CHAR;

    return anchor === 'start' ? [x, x + width] : [x - width, x];
}

type Placed = { from: number; to: number; y: number };

/** The name already placed that `name` would run over: beside it across, and less than a line away. */
function clashWith(name: Placed, placed: Placed[]): Placed | undefined {
    return placed.find(
        (other) =>
            other.from < name.to &&
            name.from < other.to &&
            Math.abs(other.y - name.y) < LABEL_LINE,
    );
}

/**
 * The line of each point's name (in the order given): from the top down, a name that would run over one already placed
 * beside it moves down until a whole line separates them. Names that do not meet across stay where they are.
 */
export function pointLabelsY(labels: PointLabel[]): number[] {
    const names: Placed[] = labels.map((label) => {
        const [from, to] = across(label);

        return { from, to, y: label.y };
    });
    const placed: Placed[] = [];

    for (const name of names.toSorted((a, b) => a.y - b.y)) {
        for (
            let clash = clashWith(name, placed);
            clash !== undefined;
            clash = clashWith(name, placed)
        ) {
            name.y = clash.y + LABEL_LINE;
        }
        placed.push(name);
    }

    return names.map((name) => name.y);
}

export type ScaleRow = {
    label: string;
    distribution: number[];
    favorable: number;
};

/** The stacked rows of a scale (one, from the share of each of its points) or of a matrix (one per row). */
export function scaleRows(
    result: Pick<
        SurveyQuestionResult,
        'type' | 'options' | 'favorable' | 'matrix'
    >,
): ScaleRow[] {
    if (result.type === 'matrix') {
        return (result.matrix ?? []).map((row) => ({
            label: row.row,
            distribution: row.distribution,
            favorable: row.favorable,
        }));
    }

    return [
        {
            label: 'Favorable',
            distribution: (result.options ?? []).map((option) => option.pct),
            favorable: result.favorable ?? 0,
        },
    ];
}
