import { describe, expect, it } from 'vite-plus/test';

import {
    clock,
    duration,
    trackDay,
    trackTicks,
    trackWindow,
    type TrackDay,
} from '@/lib/attendance/day-track';

const at = (hours: number, minutes = 0): number => hours * 60 + minutes;

const day = (patch: Partial<TrackDay> = {}): TrackDay => ({
    marks: [
        { at: at(8), kind: 'online', label: 'Entrada', type: 'start' },
        { at: at(12), kind: 'online', label: 'Salida', type: 'end' },
        { at: at(13), kind: 'online', label: 'Entrada', type: 'start' },
        { at: at(17), kind: 'offline', label: 'Salida', type: 'end' },
    ],
    scheduledStart: null,
    tolerance: 0,
    overtimeMinutes: 0,
    overTwelve: false,
    open: null,
    ...patch,
});

describe('clock and duration', () => {
    it('writes the time of the day and marks the next day', () => {
        expect(clock(at(9, 5))).toBe('09:05');
        expect(clock(at(24))).toBe('00:00 +1');
        expect(clock(at(25, 30))).toBe('01:30 +1');
    });

    it('writes a duration with minutes always in two digits', () => {
        expect(duration(485)).toBe('8 h 05 min');
        expect(duration(60)).toBe('1 h 00 min');
        expect(duration(23)).toBe('0 h 23 min');
    });
});

describe('trackWindow', () => {
    it('is the whole hour around the marks, at least 10 hours wide', () => {
        expect(trackWindow([day()])).toEqual({ from: at(7), to: at(18) });
        expect(
            trackWindow([
                day({
                    marks: [
                        {
                            at: at(9),
                            kind: 'online',
                            label: 'Entrada',
                            type: 'start',
                        },
                    ],
                }),
            ]),
        ).toEqual({ from: at(8), to: at(18) });
    });

    it('is shared: the earliest and the latest of every day, the scheduled start included', () => {
        const early = day({ scheduledStart: at(5, 30) });
        const night = day({
            marks: [
                { at: at(22), kind: 'online', label: 'Entrada', type: 'start' },
                { at: at(30), kind: 'online', label: 'Salida', type: 'end' },
            ],
        });

        expect(trackWindow([early, night])).toEqual({
            from: at(4),
            to: at(31),
        });
    });
});

describe('trackTicks', () => {
    it('puts a tick every two hours, as a percentage of the window', () => {
        const ticks = trackTicks({ from: at(8), to: at(18) });

        expect(ticks.map((tick) => tick.label)).toEqual([
            '08:00',
            '10:00',
            '12:00',
            '14:00',
            '16:00',
            '18:00',
        ]);
        expect(ticks[0]?.percent).toBe(0);
        expect(ticks[5]?.percent).toBe(100);
    });
});

describe('trackDay', () => {
    const window = { from: at(7), to: at(18) };

    it('shades each worked stretch and the pause between them', () => {
        const { segments } = trackDay(day(), window);

        expect(segments.map((segment) => segment.kind)).toEqual([
            'worked',
            'pause',
            'worked',
        ]);
        expect(segments[0]?.tip).toBe('Trabajó de 08:00 a 12:00 · 4 h 00 min');
        expect(segments[1]?.tip).toBe('Pausa de 12:00 a 13:00 · 1 h 00 min');
    });

    it('cuts the overtime off the tail of the last stretch', () => {
        const { segments } = trackDay(day({ overtimeMinutes: 90 }), window);
        const last = segments.filter((s) => s.kind !== 'pause').slice(-2);

        expect(last.map((segment) => segment.kind)).toEqual([
            'worked',
            'overtime',
        ]);
        expect(last[1]?.from).toBe(at(15, 30));
        expect(last[1]?.tip).toContain('Tiempo extra · 1 h 30 min');
    });

    it('never makes the overtime longer than the stretch', () => {
        const { segments } = trackDay(
            day({
                marks: [
                    {
                        at: at(8),
                        kind: 'online',
                        label: 'Entrada',
                        type: 'start',
                    },
                    { at: at(9), kind: 'online', label: 'Salida', type: 'end' },
                ],
                overtimeMinutes: 500,
            }),
            window,
        );

        expect(segments.map((segment) => segment.kind)).toEqual(['overtime']);
    });

    it('marks the overtime as serious past twelve hours', () => {
        const { segments } = trackDay(
            day({ overtimeMinutes: 60, overTwelve: true }),
            window,
        );

        expect(segments.find((s) => s.kind === 'overtime')?.serious).toBe(true);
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

    it('shows a stretch closed by a requested mark as the one that would be added', () => {
        const { segments } = trackDay(
            day({
                marks: [
                    {
                        at: at(8),
                        kind: 'online',
                        label: 'Entrada',
                        type: 'start',
                    },
                    { at: at(17), kind: 'asked', label: 'Salida', type: 'end' },
                ],
            }),
            window,
        );

        expect(segments[0]?.kind).toBe('asked');
        expect(segments[0]?.tip).toContain('se sumaría');
    });
});

describe('trackDay marks and words', () => {
    const window = { from: at(7), to: at(18) };

    it('places marks as a percentage with their own tip and shape', () => {
        const { marks } = trackDay(day(), window);

        expect(marks.map((mark) => mark.kind)).toEqual([
            'online',
            'online',
            'online',
            'offline',
        ]);
        expect(marks[0]?.percent).toBeCloseTo((60 / 660) * 100);
        expect(marks[0]?.tip).toBe('Entrada 08:00');
    });

    it('continues past midnight on the same axis', () => {
        const { segments } = trackDay(
            day({
                marks: [
                    {
                        at: at(22),
                        kind: 'online',
                        label: 'Entrada',
                        type: 'start',
                    },
                    {
                        at: at(30),
                        kind: 'online',
                        label: 'Salida',
                        type: 'end',
                    },
                ],
            }),
            { from: at(21), to: at(31) },
        );

        expect(segments[0]?.tip).toBe(
            'Trabajó de 22:00 a 06:00 +1 · 8 h 00 min',
        );
    });

    it('draws the scheduled start with its tolerance', () => {
        const { schedule } = trackDay(
            day({ scheduledStart: at(8), tolerance: 10 }),
            window,
        );

        expect(schedule?.tip).toBe(
            'Entrada pactada 08:00 · con tolerancia de 10 min',
        );
        expect(trackDay(day(), window).schedule).toBeNull();
    });

    it('says the whole day in one sentence for a screen reader', () => {
        expect(trackDay(day(), window).said).toBe(
            'Entrada 08:00, Salida 12:00, Entrada 13:00, Salida 17:00 (sin conexión)',
        );
        expect(trackDay(day({ marks: [] }), window).said).toBe('sin marcas');
    });
});
