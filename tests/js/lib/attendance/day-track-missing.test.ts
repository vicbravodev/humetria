import { describe, expect, it } from 'vite-plus/test';

import { trackDay, type TrackDay } from '@/lib/attendance/day-track';

const at = (hours: number, minutes = 0): number => hours * 60 + minutes;

const day = (patch: Partial<TrackDay> = {}): TrackDay => ({
    marks: [],
    scheduledStart: null,
    tolerance: 0,
    overtimeMinutes: 0,
    overTwelve: false,
    open: null,
    ...patch,
});

/** A day missing a mark: the start before an end, or the end after a start. */
describe('trackDay with the start missing', () => {
    const window = { from: at(7), to: at(18) };

    it('leaves the stretch before an end without its start open, and says the start is missing', () => {
        const { segments, said } = trackDay(
            day({
                marks: [
                    {
                        at: at(15),
                        kind: 'online',
                        label: 'Salida',
                        type: 'end',
                    },
                ],
            }),
            window,
        );

        expect(segments).toHaveLength(1);
        expect(segments[0]?.kind).toBe('open');
        expect(segments[0]?.before).toBe(true);
        expect(segments[0]?.from).toBe(at(15));
        expect(segments[0]?.tip).toBe(
            'Sin marca de entrada: este tramo no cuenta hasta que se corrija o se agregue',
        );
        expect(said).toBe('Salida 15:00, sin marca de entrada');
    });

    it('pairs the marks by what they are when the start is missing: a break is a pause, never worked', () => {
        const { segments } = trackDay(
            day({
                marks: [
                    {
                        at: at(12),
                        kind: 'online',
                        label: 'Salida a comer',
                        type: 'break_start',
                    },
                    {
                        at: at(13),
                        kind: 'online',
                        label: 'Regreso de comer',
                        type: 'break_end',
                    },
                    {
                        at: at(17),
                        kind: 'online',
                        label: 'Salida',
                        type: 'end',
                    },
                ],
            }),
            window,
        );

        expect(
            segments.map((segment) => [segment.kind, segment.before]),
        ).toEqual([
            ['open', true],
            ['pause', false],
            ['worked', false],
        ]);
    });
});

describe('trackDay with the end missing', () => {
    const window = { from: at(7), to: at(18) };

    it('leaves the stretch after a start without its end open, after it', () => {
        const { segments, said } = trackDay(
            day({
                marks: [
                    {
                        at: at(8),
                        kind: 'online',
                        label: 'Entrada',
                        type: 'start',
                    },
                ],
            }),
            window,
        );

        expect(segments[0]?.before).toBe(false);
        expect(segments[0]?.tip).toContain('Sin marca de salida');
        expect(said).toBe('Entrada 08:00, sin marca de salida');
    });

    it('leaves a stretch without an end open, and says it does not count', () => {
        const { segments } = trackDay(
            day({
                marks: [
                    {
                        at: at(8),
                        kind: 'online',
                        label: 'Entrada',
                        type: 'start',
                    },
                ],
                open: 'stale',
            }),
            window,
        );

        expect(segments).toHaveLength(1);
        expect(segments[0]?.kind).toBe('open');
        expect(segments[0]?.tip).toContain('no cuenta');
    });

    it('draws no open stretch while the day is still running', () => {
        const { segments } = trackDay(
            day({
                marks: [
                    {
                        at: at(8),
                        kind: 'online',
                        label: 'Entrada',
                        type: 'start',
                    },
                ],
                open: 'running',
            }),
            window,
        );

        expect(segments).toEqual([]);
    });
});
