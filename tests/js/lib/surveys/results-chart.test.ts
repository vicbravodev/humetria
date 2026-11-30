import { describe, expect, it } from 'vite-plus/test';

import {
    matrixDomain,
    matrixScales,
    PLOT,
    PLOT_INSET,
    project,
    scaleRows,
    trendDomain,
} from '@/lib/surveys/results-chart';

describe('the domain of the priority matrix', () => {
    it('starts the favorable axis at 50 % unless a point or the average goes lower, and ends it at 100', () => {
        expect(
            matrixDomain(
                [
                    { favorable: 69, weight: 0.48 },
                    { favorable: 91, weight: 0.55 },
                ],
                81,
            ).x,
        ).toEqual([50, 100]);
        expect(matrixDomain([{ favorable: 34, weight: 0.2 }], 41).x).toEqual([
            30, 100,
        ]);
        expect(matrixDomain([{ favorable: 60, weight: 0.2 }], 8).x).toEqual([
            0, 100,
        ]);
    });

    it('keeps zero on the weight axis and reaches the widest weight, a negative one included', () => {
        expect(
            matrixDomain(
                [
                    { favorable: 70, weight: 0.62 },
                    { favorable: 80, weight: 0.12 },
                ],
                75,
            ).y,
        ).toEqual([0, 0.7]);
        expect(
            matrixDomain(
                [
                    { favorable: 70, weight: -0.25 },
                    { favorable: 80, weight: 0.31 },
                ],
                75,
            ).y,
        ).toEqual([-0.3, 0.4]);
        expect(matrixDomain([{ favorable: 70, weight: 0 }], 75).y).toEqual([
            0, 0.1,
        ]);
    });
});

describe('the domain of the trend', () => {
    it('fits the index, its goal and zero, with a margin', () => {
        expect(trendDomain('recommend', [46, 42], 50)).toEqual([0, 60]);
        expect(trendDomain('recommend', [-12, 20], null)).toEqual([-20, 30]);
        expect(trendDomain('recommend', [], null)).toEqual([0, 10]);
    });

    it('draws a favorable share from 0 to 100', () => {
        expect(trendDomain('scale', [78], 90)).toEqual([0, 100]);
    });
});

describe('a projection onto the drawing', () => {
    it('maps a value of the domain onto the range, inverted ranges included', () => {
        expect(project(75, [50, 100], [60, 620])).toBe(340);
        expect(project(0.35, [0, 0.7], [360, 20])).toBe(190);
        expect(project(5, [5, 5], [0, 100])).toBe(0);
    });
});

describe('the rows of a scale or a matrix', () => {
    it('reads a scale as one row from the share of each point, and a matrix row by row', () => {
        const options = [10, 10, 20, 30, 30].map((pct, point) => ({
            label: String(point + 1),
            count: pct,
            pct,
        }));

        expect(
            scaleRows({ type: 'scale', options, favorable: 60, matrix: null }),
        ).toEqual([
            {
                label: 'Favorable',
                distribution: [10, 10, 20, 30, 30],
                favorable: 60,
            },
        ]);
        expect(
            scaleRows({
                type: 'matrix',
                options: null,
                favorable: 70,
                matrix: [
                    {
                        row: 'Domina el tema',
                        distribution: [0, 0, 30, 40, 30],
                        favorable: 70,
                    },
                ],
            }),
        ).toEqual([
            {
                label: 'Domina el tema',
                distribution: [0, 0, 30, 40, 30],
                favorable: 70,
            },
        ]);
    });
});

describe('where the points of the priority matrix land', () => {
    it('keeps a point at 100 % or at the widest weight inside the frame, clear of the names of the quadrants', () => {
        const { domain, x, y } = matrixScales(
            [
                { favorable: 40, weight: 0 },
                { favorable: 100, weight: 1 },
            ],
            75,
        );

        expect(domain).toEqual({ x: [40, 100], y: [0, 1] });
        expect(PLOT_INSET).toEqual({ x: 16, y: 44 });
        expect(x(40)).toBe(PLOT.left + 16);
        expect(x(100)).toBe(PLOT.right - 16);
        expect(y(0)).toBe(PLOT.bottom - 44);
        expect(y(1)).toBe(PLOT.top + 44);
        expect(x(70)).toBe((PLOT.left + PLOT.right) / 2);
    });
});
