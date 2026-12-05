/**
 * The drawn signature as the server keeps it (`Signatures\Data\Stroke`): only coordinates, in integers inside a box of
 * 1000 × 400, never pressure, speed or time (biometric data). From 1 to 40 lines, each of 2 to 500 points, 4 000 in all.
 */

/** A point where the finger or the pen passed, in the pad's own pixels. */
export type Point = { x: number; y: number };

/** The stroke the server takes. */
export type StrokeInput = {
    w: 1000;
    h: 400;
    strokes: [number, number][][];
};

export const STROKE_WIDTH = 1000;
export const STROKE_HEIGHT = 400;
export const MAX_LINES = 40;
export const MAX_POINTS_PER_LINE = 500;
export const MAX_POINTS = 4000;

function inside(point: Point, box: { width: number; height: number }) {
    return (
        point.x >= 0 &&
        point.y >= 0 &&
        point.x <= box.width &&
        point.y <= box.height
    );
}

function fits(lines: Point[][]) {
    const total = lines.reduce((sum, line) => sum + line.length, 0);

    return (
        lines.length >= 1 &&
        lines.length <= MAX_LINES &&
        total <= MAX_POINTS &&
        lines.every(
            (line) => line.length >= 2 && line.length <= MAX_POINTS_PER_LINE,
        )
    );
}

/**
 * The lines drawn on a pad of `box` pixels, scaled to the 1000 × 400 box with one scale for both axes (the pad is 5:2, but a
 * pad of another shape keeps the signature's shape, centred, instead of squashing it); null for anything the server would
 * refuse (no line, too many, a line too short or too long, a point out of the pad).
 */
export function normalizeStroke(
    points: Point[][],
    box: { width: number; height: number },
): StrokeInput | null {
    if (box.width <= 0 || box.height <= 0 || !fits(points)) {
        return null;
    }

    if (!points.every((line) => line.every((point) => inside(point, box)))) {
        return null;
    }

    const scale = Math.min(
        STROKE_WIDTH / box.width,
        STROKE_HEIGHT / box.height,
    );
    const left = (STROKE_WIDTH - box.width * scale) / 2;
    const top = (STROKE_HEIGHT - box.height * scale) / 2;

    return {
        w: STROKE_WIDTH,
        h: STROKE_HEIGHT,
        strokes: points.map((line) =>
            line.map((point): [number, number] => [
                Math.round(left + point.x * scale),
                Math.round(top + point.y * scale),
            ]),
        ),
    };
}

/** Nothing was drawn yet: no line of two points (a tap leaves one). */
export function isBlank(lines: Point[][]): boolean {
    return !lines.some((line) => line.length >= 2);
}
