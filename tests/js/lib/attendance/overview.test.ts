import { describe, expect, it } from 'vitest';
import {
    absentNote,
    flagLabel,
    hoursSplit,
    rowHours,
    scheduleSearch,
    hoursText,
    internalCapNote,
    overviewQuery,
    overviewRibbon,
    quietWeek,
    weekBadge,
    weekLinkLabel,
    weekNotes,
} from '@/lib/attendance/overview';

describe('overviewQuery', () => {
    it('sends only what differs from the default view', () => {
        expect(
            overviewQuery({ q: '  ', status: 'all', week: '', center: '' }),
        ).toEqual({});
        expect(
            overviewQuery({
                q: ' Ana ',
                status: 'at_risk',
                week: '2026-11-02',
                center: 'c-1',
            }),
        ).toEqual({
            q: 'Ana',
            status: 'at_risk',
            week: '2026-11-02',
            center: 'c-1',
        });
    });
});

describe('flagLabel', () => {
    it('names each legal limit in plain Spanish', () => {
        expect(flagLabel('day_over_12_hours')).toBe('Un día de más de 12 h');
        expect(flagLabel('daily_overtime_over_4')).toBe(
            'Más de 4 h extra en un día',
        );
        expect(flagLabel('overtime_days_over_4')).toBe(
            'Horas extra en más de 4 días',
        );
        expect(flagLabel('weekly_overtime_over_cap')).toBe(
            'Rebasó el tope semanal de horas extra',
        );
        expect(flagLabel('triple_cap_exceeded')).toBe(
            'Más de 4 h al triple en la semana',
        );
        expect(flagLabel('something_new')).toBe('Rebasó un tope legal');
    });
});

describe('hoursText', () => {
    it('gives the ordinary hours and the overtime only when there is some', () => {
        expect(hoursText(2400, 0)).toBe('40 h');
        expect(hoursText(480, 90)).toBe('8 h · 1 h 30 min extra');
        expect(hoursText(0, 0)).toBe('Sin horas');
    });
});

describe('weekBadge', () => {
    it('says Sin marcas of an ended week with none: there is nothing to confirm', () => {
        expect(weekBadge('no_marks', true)).toEqual({
            label: 'Sin marcas',
            variant: 'secondary',
        });
    });

    it('says where a person stands with the week', () => {
        expect(weekBadge('confirmed', true)).toEqual({
            label: 'Confirmada',
            variant: 'success',
        });
        expect(weekBadge('disputed', true)).toEqual({
            label: 'Objetada',
            variant: 'destructive',
        });
        expect(weekBadge('pending', true)).toEqual({
            label: 'Sin confirmar',
            variant: 'warning',
        });
    });

    it('keeps a week in course apart: nobody can answer it yet', () => {
        expect(weekBadge('pending', false)).toEqual({
            label: 'En curso',
            variant: 'secondary',
        });
    });

    it('says who was away with nothing to answer, never vacations or leave', () => {
        expect(weekBadge('away', true)).toEqual({
            label: 'Ausente',
            variant: 'secondary',
        });
    });
});

describe('weekNotes', () => {
    it('lists the limits broken, or warns of a week near the cap', () => {
        expect(
            weekNotes({ flags: ['day_over_12_hours'], atRisk: true }),
        ).toEqual(['Un día de más de 12 h']);
        expect(weekNotes({ flags: [], atRisk: true })).toEqual([
            'Cerca del tope de horas extra',
        ]);
        expect(weekNotes({ flags: [], atRisk: false })).toEqual([]);
    });
});

describe('internalCapNote', () => {
    it('says the internal cap a week went past, with its hours, and nothing under it', () => {
        expect(internalCapNote(6)).toBe('Pasó tu tope de 6 h');
        expect(internalCapNote(1)).toBe('Pasó tu tope de 1 h');
        expect(internalCapNote(null)).toBeNull();
    });
});

describe('quietWeek', () => {
    const calm = {
        flags: [],
        atRisk: false,
        hasSchedule: true,
        scheduleStartsOn: null,
        absentDays: [],
        dispute: null,
        overInternalCap: null,
    };

    it('is quiet with nothing to tell of the week', () => {
        expect(quietWeek(calm)).toBe(true);
    });

    it('is not with any notice, the internal cap passed included', () => {
        expect(quietWeek({ ...calm, overInternalCap: 6 })).toBe(false);
        expect(quietWeek({ ...calm, atRisk: true })).toBe(false);
        expect(quietWeek({ ...calm, absentDays: [1] })).toBe(false);
        expect(quietWeek({ ...calm, hasSchedule: false })).toBe(false);
        expect(quietWeek({ ...calm, scheduleStartsOn: '2026-11-09' })).toBe(
            false,
        );
        expect(
            quietWeek({
                ...calm,
                dispute: { id: 'w1', reason: null, resolution: null },
            }),
        ).toBe(false);
    });
});

describe('hoursSplit', () => {
    it('gives the hours of the week as a total and, apart, the overtime', () => {
        expect(hoursSplit(2400, 300)).toEqual({
            total: '45 h',
            extra: '5 h extra',
        });
        expect(hoursSplit(480, 90)).toEqual({
            total: '9 h 30 min',
            extra: '1 h 30 min extra',
        });
    });

    it('has no extra line without overtime, and says so when nothing was worked', () => {
        expect(hoursSplit(2400, 0)).toEqual({ total: '40 h', extra: null });
        expect(hoursSplit(0, 0)).toEqual({ total: 'Sin horas', extra: null });
    });
});

describe("days away in RH's overview", () => {
    const days = [
        { worked: 0, overtime: 0 },
        { worked: 600, overtime: 120 },
        { worked: 0, overtime: 0 },
    ];

    it('marks on the ribbon the days the person was away', () => {
        expect(overviewRibbon({ days, absentDays: [0, 2] })).toEqual([
            { worked: 0, overtime: 0, absent: true },
            { worked: 600, overtime: 120, absent: false },
            { worked: 0, overtime: 0, absent: true },
        ]);
    });

    it('says how many days, and nothing when none', () => {
        expect(absentNote([])).toBeNull();
        expect(absentNote([1])).toBe('Ausente 1 día');
        expect(absentNote([1, 2, 6])).toBe('Ausente 3 días');
    });
});

describe('weekLinkLabel: a week named by its days', () => {
    it('names the month once when the week is in one month', () => {
        expect(weekLinkLabel('2026-11-16')).toBe('Semana del 16 al 22 de nov');
    });

    it('names both months when it crosses into the next', () => {
        expect(weekLinkLabel('2026-11-30')).toBe(
            'Semana del 30 de nov al 6 de dic',
        );
        expect(weekLinkLabel('2026-12-28')).toBe(
            'Semana del 28 de dic al 3 de ene',
        );
    });
});

describe('the hours worked on a rest day (criterio 2.9)', () => {
    it('are part of the week of a person, named apart from the extra', () => {
        expect(hoursSplit(0, 0, 480)).toEqual({
            total: '8 h',
            extra: '8 h en descanso',
        });
        expect(hoursSplit(2400, 300, 360)).toEqual({
            total: '51 h',
            extra: '5 h extra · 6 h en descanso',
        });
    });
});

describe('rowHours', () => {
    const none = { ordinaryMinutes: 0, overtimeMinutes: 0, restDayMinutes: 0 };

    it('says a week under way with nothing yet as that, not as no hours', () => {
        expect(rowHours(none, false)).toEqual({
            total: '—',
            extra: 'Sin marcas esta semana',
        });
        expect(rowHours(none, true)).toEqual({
            total: 'Sin horas',
            extra: null,
        });
        expect(rowHours({ ...none, ordinaryMinutes: 480 }, false)).toEqual({
            total: '8 h',
            extra: null,
        });
    });
});

describe('scheduleSearch', () => {
    it('looks among the unscheduled only for whoever has no schedule at all', () => {
        expect(scheduleSearch({ name: 'Ana', scheduleStartsOn: null })).toEqual(
            { q: 'Ana', status: 'unscheduled' },
        );
        expect(
            scheduleSearch({ name: 'Ana', scheduleStartsOn: '2026-12-04' }),
        ).toEqual({ q: 'Ana' });
    });
});
