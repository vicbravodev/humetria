import { describe, expect, it } from 'vite-plus/test';
import {
    dayMarks,
    dayNote,
    dayRange,
    dayRows,
    plannedStart,
    restLabel,
} from '@/lib/attendance/person';
import type { PersonDay, PersonMark } from '@/types';

const mark = (overrides: Partial<PersonMark> = {}): PersonMark => ({
    id: 'm1',
    type: 'start',
    time: '08:00',
    nextDay: false,
    corrected: false,
    reason: null,
    evidence: 'strong',
    offline: false,
    review: null,
    qr: 'read',
    location: 'in_zone',
    key: 'passkey',
    ...overrides,
});

const day = (overrides: Partial<PersonDay> = {}): PersonDay => ({
    date: '2026-11-23',
    marks: [mark(), mark({ id: 'm2', type: 'end', time: '17:00' })],
    workedMinutes: 540,
    scheduledMinutes: 480,
    overtimeMinutes: 60,
    restDay: false,
    missingEnd: false,
    uncovered: false,
    scheduledStart: 480,
    tolerance: 10,
    ...overrides,
});

describe('the rows of the week', () => {
    it('folds the rest days without marks into one row at the end; a rest day with marks or away keeps its own', () => {
        const days = [
            day({ date: '2026-11-23' }),
            day({ date: '2026-11-24', restDay: true, marks: [] }),
            day({ date: '2026-11-28', restDay: true }),
            day({ date: '2026-11-29', restDay: true, marks: [] }),
            day({
                date: '2026-11-25',
                restDay: true,
                marks: [],
                absence: 'vacation',
            }),
        ];

        expect(
            dayRows(days).map((row) =>
                row.kind === 'day' ? row.day.date : row.days.map((d) => d.date),
            ),
        ).toEqual([
            '2026-11-23',
            '2026-11-28',
            '2026-11-25',
            ['2026-11-24', '2026-11-29'],
        ]);
        expect(dayRows([day()])).toHaveLength(1);
    });

    it('gives its own row to a rest day without marks that has a correction waiting', () => {
        const rest = [
            day({ date: '2026-11-28', restDay: true, marks: [] }),
            day({ date: '2026-11-29', restDay: true, marks: [] }),
        ];

        expect(
            dayRows(rest, ['2026-11-28']).map((row) =>
                row.kind === 'day' ? row.day.date : row.days.map((d) => d.date),
            ),
        ).toEqual(['2026-11-28', ['2026-11-29']]);
    });

    it('names the rest days together', () => {
        expect(
            restLabel([
                day({ date: '2026-11-28' }),
                day({ date: '2026-11-29' }),
            ]),
        ).toBe('Sábado y domingo');
        expect(restLabel([day({ date: '2026-11-29' })])).toBe('Domingo');
        expect(
            restLabel([
                day({ date: '2026-11-25' }),
                day({ date: '2026-11-28' }),
                day({ date: '2026-11-29' }),
            ]),
        ).toBe('Miércoles, sábado y domingo');
    });

    it('says the range of a day, its missing end, its running day and the agreed start', () => {
        expect(dayRange(day())).toBe('08:00 – 17:00');
        expect(
            dayRange(
                day({
                    marks: [
                        mark(),
                        mark({ type: 'end', time: '01:00', nextDay: true }),
                    ],
                }),
            ),
        ).toBe('08:00 – 01:00 (día siguiente)');
        expect(dayRange(day({ marks: [mark()], missingEnd: true }))).toBe(
            '08:00 – sin salida',
        );
        expect(dayRange(day({ marks: [mark()] }))).toBe('08:00 – en curso');
        expect(dayRange(day({ marks: [] }))).toBe('Sin marcas');
        expect(plannedStart(day())).toBe('Entra 08:00');
        expect(plannedStart(day({ scheduledStart: null }))).toBeNull();
        // Begun on a visit to a center on another clock: the start agreed there, at its clock.
        expect(
            plannedStart(
                day({
                    scheduledStart: 540,
                    visitStart: { center: 'Oficinas Tijuana', at: 660 },
                }),
            ),
        ).toBe('Entra 09:00 en Oficinas Tijuana');
    });
});

describe('dayMarks', () => {
    it('gives the marks of a day with the date each fell on, for RH to correct one', () => {
        expect(
            dayMarks(
                day({
                    marks: [
                        mark(),
                        mark({
                            id: 'm2',
                            type: 'end',
                            time: '01:00',
                            nextDay: true,
                        }),
                    ],
                }),
            ),
        ).toEqual([
            { id: 'm1', type: 'start', date: '2026-11-23', time: '08:00' },
            { id: 'm2', type: 'end', date: '2026-11-24', time: '01:00' },
        ]);
    });
});

describe('dayNote', () => {
    it('says under the range what the day misses, how late it started, or that the person was away', () => {
        expect(dayNote(day({ missingEnd: true, lateMinutes: 12 }))).toEqual({
            text: 'Sin salida',
            warn: true,
        });
        expect(dayNote(day({ lateMinutes: 12 }))).toEqual({
            text: '12 min tarde',
            warn: true,
        });
        expect(dayNote(day({ lateMinutes: 0, absence: 'vacation' }))).toEqual({
            text: 'Vacaciones',
            warn: false,
        });
        expect(dayNote(day())).toEqual({ text: '', warn: false });
    });
});
