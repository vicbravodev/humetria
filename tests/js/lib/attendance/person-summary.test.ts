import { describe, expect, it } from 'vite-plus/test';
import {
    lineTodo,
    lineWarns,
    scheduleAction,
    scheduleCaption,
    scheduleRows,
    startsText,
    weekToResolve,
} from '@/lib/attendance/person-summary';
import type { PersonDay, PersonMark, PersonSchedule } from '@/types';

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
    date: '2026-11-24',
    marks: [],
    workedMinutes: 0,
    scheduledMinutes: 480,
    overtimeMinutes: 0,
    restDay: false,
    missingEnd: false,
    uncovered: false,
    scheduledStart: 480,
    tolerance: 10,
    ...overrides,
});

describe('weekToResolve', () => {
    it('counts the missing ends, the marks waiting for RH and the requests waiting, and names them', () => {
        const resolve = weekToResolve(
            [
                day({ missingEnd: true }),
                day({
                    date: '2026-11-27',
                    marks: [
                        mark({ offline: true, review: 'pending' }),
                        mark({ offline: true, review: 'pending' }),
                        mark({ offline: true, review: 'verified' }),
                    ],
                }),
            ],
            [
                {
                    id: 'r1',
                    markId: null,
                    type: 'end',
                    day: '2026-11-24',
                    date: '2026-11-24',
                    time: '16:30',
                    previous: null,
                    status: 'pending',
                    superseded: false,
                    note: null,
                },
                {
                    id: 'r2',
                    markId: null,
                    type: 'start',
                    day: '2026-11-26',
                    date: '2026-11-26',
                    time: '08:00',
                    previous: null,
                    status: 'approved',
                    superseded: false,
                    note: null,
                },
            ],
        );

        expect(resolve).toEqual({
            count: 4,
            note: 'Falta la salida del martes · 2 marcas sin conexión por verificar · 1 solicitud de corrección',
        });
    });

    it('says when nothing is left, and the plurals', () => {
        expect(weekToResolve([day()], [])).toEqual({
            count: 0,
            note: 'Nada por resolver',
        });
        expect(
            weekToResolve(
                [
                    day({ missingEnd: true }),
                    day({
                        date: '2026-11-25',
                        missingEnd: true,
                        marks: [mark({ offline: true, review: 'pending' })],
                    }),
                ],
                [
                    {
                        id: 'r1',
                        markId: null,
                        type: 'end',
                        day: '2026-11-24',
                        date: '2026-11-24',
                        time: '16:30',
                        previous: null,
                        status: 'pending',
                        superseded: false,
                        note: null,
                    },
                    {
                        id: 'r2',
                        markId: null,
                        type: 'end',
                        day: '2026-11-25',
                        date: '2026-11-25',
                        time: '16:30',
                        previous: null,
                        status: 'pending',
                        superseded: false,
                        note: null,
                    },
                ],
            ).note,
        ).toBe(
            'Faltan 2 salidas · 1 marca sin conexión por verificar · 2 solicitudes de corrección',
        );
    });
});

describe('lineTodo', () => {
    it('says what a week of the eight still has, or a dash', () => {
        expect(lineTodo({ missingEnds: 0, toVerify: 0 })).toBe('—');
        expect(lineTodo({ missingEnds: 1, toVerify: 0 })).toBe(
            'Falta 1 salida',
        );
        expect(lineTodo({ missingEnds: 2, toVerify: 3 })).toBe(
            'Faltan 2 salidas · 3 por verificar',
        );
        expect(lineTodo({ missingEnds: 0, toVerify: 1 })).toBe(
            '1 por verificar',
        );
    });
});

describe('lineTodo of a week with no marks', () => {
    const line = { missingEnds: 0, toVerify: 0 };

    it('says how many days of an agreed schedule were left uncovered', () => {
        expect(lineTodo({ ...line, uncoveredDays: 1 })).toBe(
            '1 día laborable sin cubrir (había horario)',
        );
        expect(lineTodo({ ...line, uncoveredDays: 5 })).toBe(
            '5 días laborables sin cubrir (había horario)',
        );
        expect(lineTodo({ ...line, uncoveredDays: 0 })).toBe('—');
    });
});

describe('a schedule that starts later', () => {
    it('offers to see it, and to fix one only to whoever has none', () => {
        const none = { days: null, startsOn: null };

        expect(scheduleAction(none, true)).toBe('Fijar horario');
        expect(
            scheduleAction({ days: null, startsOn: '2026-12-04' }, true),
        ).toBe('Ver horario');
        expect(scheduleAction({ days: [], startsOn: null }, true)).toBe(
            'Cambiar horario',
        );
        expect(scheduleAction(none, false)).toBe('Ver en Horarios');
    });

    it('is said by its day, never as no schedule', () => {
        expect(startsText('2026-12-04')).toBe('Su horario empieza el 4 dic');
        expect(
            scheduleCaption({
                days: null,
                validFrom: null,
                remote: false,
                startsOn: '2026-12-04',
            }),
        ).toBe('Su horario empieza el 4 dic.');
    });
});

describe('scheduleRows', () => {
    const schedule = (
        overrides: Partial<PersonSchedule> = {},
    ): PersonSchedule => ({
        days: [
            { minutes: 480, start: 480 },
            { minutes: 480, start: 480 },
            { minutes: 480, start: null },
            ...Array.from({ length: 2 }, () => ({ minutes: 480, start: 480 })),
            { minutes: 0, start: null },
            { minutes: 0, start: null },
        ],
        validFrom: '2026-10-01',
        remote: false,
        startsOn: null,
        real: [
            { start: 482, end: 1020, days: 4 },
            { start: 520, end: 1050, days: 3 },
            { start: 600, end: 900, days: 2 },
            { start: null, end: null, days: 0 },
            { start: 449, end: 960, days: 1 },
            { start: 540, end: 600, days: 1 },
            { start: null, end: null, days: 0 },
        ],
        ...overrides,
    });

    it('sets each weekday agreed beside the real average, warning past 30 minutes of difference at the start', () => {
        const rows = scheduleRows(schedule());

        expect(rows[0]).toEqual({
            day: 'Lunes',
            planned: 'Entra 08:00 · 8 h',
            real: '08:02 – 17:00',
            days: 4,
            drift: false,
        });
        expect(rows[1]?.drift).toBe(true);
        expect(rows[2]).toEqual({
            day: 'Miércoles',
            planned: '8 h',
            real: '10:00 – 15:00',
            days: 2,
            drift: false,
        });
        expect(rows[3]?.real).toBe('—');
        expect(rows[4]?.drift).toBe(true);
        expect(rows[5]).toEqual({
            day: 'Sábado',
            planned: 'Descanso',
            real: '09:00 – 10:00',
            days: 1,
            drift: false,
        });
    });

    it('holds a person with no schedule to 8 h a day and Sunday off', () => {
        const rows = scheduleRows(schedule({ days: null }));

        expect(rows[0]?.planned).toBe('8 h (sin horario)');
        expect(rows[6]?.planned).toBe('Descanso (sin horario)');
    });
});

describe('scheduleCaption', () => {
    const base = {
        startsOn: null,
        days: [],
        real: [],
        remote: false,
        validFrom: null,
    };

    it('says since when the schedule applies, and that it is remote', () => {
        expect(
            scheduleCaption({ ...base, validFrom: '2026-10-01', remote: true }),
        ).toBe('Vigente desde el jueves 1 de octubre, a distancia.');
        expect(scheduleCaption(base)).toBe('Vigente desde siempre.');
        expect(scheduleCaption({ ...base, days: null })).toBe(
            'Sin horario pactado.',
        );
    });
});

describe('lineWarns', () => {
    it('warns of what RH can act on; days left uncovered of a week with no marks are only said', () => {
        expect(lineWarns({ missingEnds: 1, toVerify: 0 })).toBe(true);
        expect(lineWarns({ missingEnds: 0, toVerify: 2 })).toBe(true);
        expect(lineWarns({ missingEnds: 0, toVerify: 0 })).toBe(false);
    });
});
