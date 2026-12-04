import { describe, expect, it } from 'vitest';
import { openStart } from '@/lib/attendance/report-add-end';
import { awayDays } from '@/lib/attendance/report-findings';
import { personDays, personRibbon } from '@/lib/attendance/report-person';
import type { ReportDay } from '@/types';

const day = (overrides: Partial<ReportDay> = {}): ReportDay => ({
    date: '2026-11-02',
    start: '08:00',
    end: '17:00',
    endDate: '2026-11-02',
    breakMinutes: 0,
    workedMinutes: 540,
    ordinaryMinutes: 480,
    doubleMinutes: 60,
    tripleMinutes: 0,
    restDayMinutes: 0,
    evidence: 'Fuerte',
    corrections: [],
    confirmation: 'confirmado',
    flags: [],
    marks: [{ id: 'm1', type: 'start', date: '2026-11-02', time: '08:00' }],
    ...overrides,
});

/** A day of vacations or a leave with nothing marked (criterio 6.1, #240). */
const away = (date: string, absence: 'vacation' | 'leave'): ReportDay =>
    day({
        date,
        start: null,
        end: null,
        endDate: null,
        workedMinutes: 0,
        ordinaryMinutes: 0,
        doubleMinutes: 0,
        evidence: '',
        confirmation: '',
        marks: [],
        absence,
    });

describe('personDays', () => {
    it('counts the days with a record apart from the days away', () => {
        expect(
            personDays([
                day(),
                day({ date: '2026-11-03' }),
                away('2026-11-04', 'vacation'),
                away('2026-11-05', 'vacation'),
                away('2026-11-06', 'leave'),
            ]),
        ).toBe('2 días · 2 de vacaciones · 1 de permiso');
    });

    it('counts a day worked while away as a day with a record', () => {
        expect(personDays([day({ absence: 'leave' })])).toBe('1 día');
    });

    it('says the days away whole when there is no other', () => {
        expect(personDays([away('2026-11-04', 'vacation')])).toBe(
            '1 día de vacaciones',
        );
        expect(
            personDays([
                away('2026-11-04', 'leave'),
                away('2026-11-05', 'leave'),
            ]),
        ).toBe('2 días de permiso');
    });
});

describe('a day away in the report', () => {
    it('is a day away on the ribbon, not a day with no hours', () => {
        expect(
            personRibbon([day(), away('2026-11-03', 'vacation')])?.slice(0, 2),
        ).toEqual([
            { worked: 540, overtime: 60 },
            { worked: 0, overtime: 0, absent: true },
        ]);
    });

    it('offers no «Agregar la salida»: there is no start to end', () => {
        expect(openStart(away('2026-11-03', 'vacation'))).toBeNull();
    });
});

describe('awayDays', () => {
    it('says the days of vacations and of leave apart from the days with marks', () => {
        expect(awayDays({ vacationDays: 3, leaveDays: 1 })).toBe(
            ' Aparte, 3 días de vacaciones y 1 de permiso.',
        );
        expect(awayDays({ vacationDays: 1, leaveDays: 0 })).toBe(
            ' Aparte, 1 día de vacaciones.',
        );
        expect(awayDays({ vacationDays: 0, leaveDays: 2 })).toBe(
            ' Aparte, 2 días de permiso.',
        );
    });

    it('says nothing without days away', () => {
        expect(awayDays({ vacationDays: 0, leaveDays: 0 })).toBe('');
    });
});
