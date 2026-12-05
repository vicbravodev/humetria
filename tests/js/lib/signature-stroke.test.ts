import { describe, expect, it } from 'vitest';
import type { Point } from '@/lib/signature-stroke';
import {
    follow,
    isBlank,
    MAX_LINES,
    MAX_POINTS,
    normalizeStroke,
    sameSize,
} from '@/lib/signature-stroke';

const BOX = { width: 500, height: 200 };

/** A line of `count` points inside the 500 × 200 px pad. */
function line(count: number, y = 100): Point[] {
    return Array.from({ length: count }, (_, i) => ({ x: i % 500, y }));
}

describe('normalizeStroke', () => {
    it('scales the points of a 500 × 200 px pad to the 1000 × 400 box, as integers', () => {
        expect(
            normalizeStroke(
                [
                    [
                        { x: 0, y: 0 },
                        { x: 250, y: 100 },
                        { x: 500, y: 200 },
                        { x: 10.3, y: 20.6 },
                    ],
                ],
                BOX,
            ),
        ).toEqual({
            w: 1000,
            h: 400,
            strokes: [
                [
                    [0, 0],
                    [500, 200],
                    [1000, 400],
                    [21, 41],
                ],
            ],
        });
    });

    it('carries only the coordinates of each point, never time nor pressure', () => {
        const drawn = [
            [
                { x: 1, y: 2, pressure: 0.5, time: 1200 },
                { x: 3, y: 4, pressure: 0.7, time: 1250 },
            ],
        ];
        const stroke = normalizeStroke(drawn, BOX);

        expect(stroke).not.toBeNull();
        expect(Object.keys(stroke ?? {})).toEqual(['w', 'h', 'strokes']);

        for (const point of stroke?.strokes.flat() ?? []) {
            expect(Object.keys(point)).toEqual(['0', '1']);
        }
    });

    it('takes 40 lines, but not 41', () => {
        expect(
            normalizeStroke(
                Array.from({ length: 40 }, () => line(2)),
                BOX,
            ),
        ).not.toBeNull();
        expect(
            normalizeStroke(
                Array.from({ length: 41 }, () => line(2)),
                BOX,
            ),
        ).toBeNull();
    });

    it('takes a line of 2 to 500 points, but not of 1 nor of 501', () => {
        expect(normalizeStroke([line(2)], BOX)).not.toBeNull();
        expect(normalizeStroke([line(500)], BOX)).not.toBeNull();
        expect(normalizeStroke([line(1)], BOX)).toBeNull();
        expect(normalizeStroke([line(501)], BOX)).toBeNull();
    });

    it('takes 4 000 points in all, but not 4 001', () => {
        const full = Array.from({ length: 8 }, () => line(500));

        expect(normalizeStroke(full, BOX)).not.toBeNull();
        expect(normalizeStroke([...full, line(2)], BOX)).toBeNull();
    });
});

describe('normalizeStroke refuses', () => {
    it('is nothing when empty', () => {
        expect(normalizeStroke([], BOX)).toBeNull();
    });

    it('is nothing with a point out of the box', () => {
        const out = [
            { x: -1, y: 10 },
            { x: 10, y: 10 },
        ];

        expect(normalizeStroke([out], BOX)).toBeNull();
        expect(
            normalizeStroke(
                [
                    [
                        { x: 10, y: 10 },
                        { x: 501, y: 10 },
                    ],
                ],
                BOX,
            ),
        ).toBeNull();
        expect(
            normalizeStroke(
                [
                    [
                        { x: 10, y: 201 },
                        { x: 10, y: 10 },
                    ],
                ],
                BOX,
            ),
        ).toBeNull();
    });

    it('is nothing for a pad with no size', () => {
        expect(
            normalizeStroke([line(2)], { width: 0, height: 200 }),
        ).toBeNull();
    });
});

describe('isBlank', () => {
    it('is blank without a line of two points', () => {
        expect(isBlank([])).toBe(true);
        expect(isBlank([line(1), line(1)])).toBe(true);
        expect(isBlank([line(1), line(2)])).toBe(false);
    });
});

describe('normalizeStroke on a pad of another shape', () => {
    it('keeps the shape of a pad that is not 5:2: one scale for both axes, centred in the box', () => {
        const square = [
            [
                { x: 0, y: 0 },
                { x: 150, y: 100 },
                { x: 300, y: 200 },
            ],
        ];
        const wide = [
            [
                { x: 0, y: 0 },
                { x: 400, y: 50 },
                { x: 800, y: 100 },
            ],
        ];

        // 300 × 200 px (3:2): the height bounds the scale (×2), the 600 wide drawing sits in the middle of the 1000.
        expect(
            normalizeStroke(square, { width: 300, height: 200 })?.strokes,
        ).toEqual([
            [
                [200, 0],
                [500, 200],
                [800, 400],
            ],
        ]);
        // 800 × 100 px (8:1): the width bounds the scale (×1.25), the 125 tall drawing sits in the middle of the 400.
        expect(
            normalizeStroke(wide, { width: 800, height: 100 })?.strokes,
        ).toEqual([
            [
                [0, 138],
                [500, 200],
                [1000, 263],
            ],
        ]);
    });
});

describe('follow', () => {
    /** One gesture of `count` points 2 px apart, zigzagging across a 600 × 240 px pad, as `follow` takes them. */
    function gesture(count: number, drawn: Point[][] = []): Point[][] {
        const current: Point[][] = [[{ x: 0, y: 120 }]];

        for (let i = 1; i < count; i++) {
            const lap = Math.floor((i * 2) / 600);
            const along = (i * 2) % 600;
            follow(drawn, current, {
                x: lap % 2 === 0 ? along : 600 - along,
                y: 100 + lap,
            });
        }

        return current;
    }

    it('keeps following one stroke longer than a line takes, going on in a new line from where it was', () => {
        const current = gesture(1200);
        const points = current.reduce((sum, line) => sum + line.length, 0);

        expect(current.length).toBe(3);
        expect(current[1]?.[0]).toEqual(current[0]?.at(-1));
        expect(points).toBe(1200 + 2);
        expect(
            normalizeStroke(current, { width: 600, height: 240 }),
        ).not.toBeNull();
    });

    it('drops a point closer than 2 px to the last one', () => {
        const current: Point[][] = [[{ x: 10, y: 10 }]];

        expect(follow([], current, { x: 11, y: 10 })).toBe(false);
        expect(follow([], current, { x: 12, y: 10 })).toBe(true);
        expect(current).toEqual([
            [
                { x: 10, y: 10 },
                { x: 12, y: 10 },
            ],
        ]);
    });

    it('stops at the limits the server takes: 4 000 points, 40 lines', () => {
        const full = Array.from({ length: 8 }, () => line(500));
        const current: Point[][] = [[{ x: 0, y: 0 }]];

        expect(follow(full, current, { x: 5, y: 5 })).toBe(false);

        const many = Array.from({ length: MAX_LINES - 1 }, () => line(2));
        const long = gesture(500, many);

        expect(follow(many, long, { x: 300, y: 50 })).toBe(false);
        expect(
            [...many, ...long].reduce((sum, l) => sum + l.length, 0),
        ).toBeLessThanOrEqual(MAX_POINTS);
        expect(
            normalizeStroke([...many, ...long], { width: 600, height: 240 }),
        ).not.toBeNull();
    });
});

describe('sameSize', () => {
    it('is the same size when only a fraction of a pixel changed', () => {
        expect(
            sameSize(
                { width: 341, height: 136.4 },
                { width: 341.2, height: 136.3 },
            ),
        ).toBe(true);
    });

    it('is another size when the pad really grew or shrank', () => {
        expect(
            sameSize(
                { width: 341, height: 136.4 },
                { width: 446, height: 178.4 },
            ),
        ).toBe(false);
        expect(
            sameSize({ width: 0, height: 0 }, { width: 341, height: 136 }),
        ).toBe(false);
    });
});
