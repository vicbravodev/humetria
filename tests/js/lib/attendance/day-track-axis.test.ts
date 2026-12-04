import { describe, expect, it } from 'vite-plus/test';

import { AXIS_LABEL_WIDTH, axisLabels } from '@/lib/attendance/day-track-axis';

const at = (hours: number): number => hours * 60;

/** Where each label sits, in px, as the axis draws it: its left and right edges. */
const boxes = (width: number, window: { from: number; to: number }) =>
    axisLabels(window, width).map((label) => {
        const x = (label.percent / 100) * width;
        const left =
            label.align === 'start'
                ? x
                : label.align === 'end'
                  ? x - AXIS_LABEL_WIDTH
                  : x - AXIS_LABEL_WIDTH / 2;

        return { left, right: left + AXIS_LABEL_WIDTH, label: label.label };
    });

describe('axisLabels', () => {
    it('labels every two hours when the axis is wide', () => {
        expect(
            axisLabels({ from: at(7), to: at(17) }, 800).map(
                (label) => label.label,
            ),
        ).toEqual(['07:00', '09:00', '11:00', '13:00', '15:00', '17:00']);
    });

    it('keeps the first label at the start and the last one at the end, never past the axis', () => {
        const labels = axisLabels({ from: at(7), to: at(17) }, 800);

        expect(labels[0]?.align).toBe('start');
        expect(labels.at(-1)?.align).toBe('end');
        expect(
            labels.slice(1, -1).every((label) => label.align === 'center'),
        ).toBe(true);
    });

    it('skips hours until no two labels touch, however narrow the axis or long the window', () => {
        for (const width of [120, 160, 190, 240, 320, 480, 640]) {
            for (const window of [
                { from: at(5), to: at(19) },
                { from: at(6), to: at(31) },
                { from: at(0), to: at(24) },
                { from: at(8), to: at(18) },
            ]) {
                const drawn = boxes(width, window);

                expect(drawn.length).toBeGreaterThan(0);
                drawn.forEach((box, index) => {
                    expect(box.left).toBeGreaterThanOrEqual(0);
                    expect(box.right).toBeLessThanOrEqual(width);
                    const next = drawn[index + 1];

                    if (next !== undefined) {
                        expect(next.left - box.right).toBeGreaterThanOrEqual(8);
                    }
                });
            }
        }
    });

    it('shows the first hour alone when there is room for just one label', () => {
        expect(
            axisLabels({ from: at(5), to: at(19) }, 60).map(
                (label) => label.label,
            ),
        ).toEqual(['05:00']);
    });

    it('labels nothing before the axis has a width', () => {
        expect(axisLabels({ from: at(5), to: at(19) }, 0)).toEqual([]);
    });
});
