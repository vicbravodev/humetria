import { describe, expect, it } from 'vite-plus/test';

import { trackDay, trackTicks, trackWindow } from '@/lib/attendance/day-track';
import { dayLabels } from '@/lib/attendance/day-track-labels';

const point = (percent: number, time: string, label: string) => ({
    percent,
    time,
    label,
});

const day = (...ats: number[]) => ({
    marks: ats.map((at) => ({
        at,
        kind: 'online' as const,
        label: 'Entrada',
        type: 'start',
    })),
    scheduledStart: null,
    tolerance: 0,
    overtimeMinutes: 0,
    overTwelve: false,
    open: null,
});

describe('the window of a day that starts right after midnight', () => {
    it('starts at 00:00, never the evening before', () => {
        const window = trackWindow([day(36, 43)]);

        expect(window).toEqual({ from: 0, to: 600 });
        expect(trackTicks(window).map((tick) => tick.label)).not.toContain(
            '-1:00',
        );
    });

    it('goes before 00:00 only for a point that is there, and says its real hour', () => {
        const window = trackWindow([day(-30, 400)]);

        expect(window.from).toBe(-120);
        expect(trackTicks(window)[0]?.label).toBe('22:00');
        expect(trackDay(day(-30), window).marks[0]?.time).toBe('23:30');
    });
});

describe('dayLabels', () => {
    const close = [
        point(6, '00:36', 'Entrada'),
        point(6.17, '00:37', 'Salida a comer'),
        point(6.5, '00:40', 'Regreso de comer'),
        point(7.17, '00:43', 'Salida'),
    ];
    const apart = [
        point(10, '09:00', 'Entrada'),
        point(50, '13:00', 'Salida a comer'),
        point(55, '14:00', 'Regreso de comer'),
        point(92, '18:00', 'Salida'),
    ];

    it('says marks too close to tell apart as one, with how many they are', () => {
        expect(
            dayLabels(close, 760).map(({ time, label }) => ({ time, label })),
        ).toEqual([{ time: '00:36 – 00:43', label: '4 marcas' }]);
    });

    it('keeps each mark its own label when there is room', () => {
        expect(dayLabels(apart, 760).map((label) => label.time)).toEqual([
            '09:00',
            '13:00',
            '14:00',
            '18:00',
        ]);
    });

    it('never lets two labels of a lane touch, or leave the line, at any width', () => {
        for (const width of [140, 300, 480, 760, 1100]) {
            for (const marks of [close, apart]) {
                const labels = dayLabels(marks, width);

                expect(labels.length).toBeGreaterThan(0);
                for (const lane of [0, 1]) {
                    const row = labels.filter((label) => label.lane === lane);
                    row.forEach((label, index) => {
                        const next = row[index + 1];

                        if (next !== undefined) {
                            expect(
                                next.left - label.left - label.width,
                            ).toBeGreaterThanOrEqual(8);
                        }
                    });
                }
                for (const label of labels) {
                    expect(label.left).toBeGreaterThanOrEqual(0);
                    expect(label.left + label.width).toBeLessThanOrEqual(
                        Math.max(width, label.width),
                    );
                }
            }
        }
    });

    it('has none before the line is measured, nor for a day with no marks', () => {
        expect(dayLabels(apart, 0)).toEqual([]);
        expect(dayLabels([], 760)).toEqual([]);
    });
});
