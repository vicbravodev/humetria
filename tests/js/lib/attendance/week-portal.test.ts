import { describe, expect, it } from 'vitest';
import { weekSpan } from '@/lib/attendance/week-fold';
import { headingDetail, totalBreakdown } from '@/lib/attendance/week-portal';
import type { WeekDay, WeekView } from '@/lib/attendance/week';

const day: WeekDay = {
    date: '2026-11-30',
    marks: [],
    workedMinutes: 600,
    scheduledMinutes: 480,
    overtimeMinutes: 120,
    restDay: false,
    missingEnd: false,
    uncovered: false,
};

const week: WeekView = {
    name: 'Ana López',
    week: { start: '2026-11-30', end: '2026-12-06' },
    status: 'pending',
    answeredAt: null,
    disputeReason: null,
    resolution: null,
    digest: 'a'.repeat(64),
    blocked: null,
    uncoveredDays: [],
    days: [day],
    requests: [],
    summary: {
        ordinaryMinutes: 480,
        overtimeMinutes: 120,
        doubleMinutes: 60,
        tripleMinutes: 0,
        restDayMinutes: 0,
        flags: [],
    },
    confirmUrl: null,
    disputeUrl: null,
    previousUrl: '/me/acme/week/2026-11-23',
    nextUrl: null,
};

describe('weekSpan, the week between the arrows of «Mi semana» (board 5)', () => {
    it.each([
        ['2026-11-30', '2026-12-06', '30 nov a 6 dic'],
        ['2026-11-09', '2026-11-15', '9 a 15 nov'],
        ['2026-12-28', '2027-01-03', '28 dic 2026 a 3 ene 2027'],
    ])(
        'says %s to %s as «%s», with the year only across two',
        (start, end, text) => {
            expect(weekSpan(start, end)).toBe(text);
        },
    );
});

describe('headingDetail, what «Mi semana» says under its title (board 5)', () => {
    it('says nothing of a week that only waits to be read, nor of a confirmed one (that goes under its days)', () => {
        expect(headingDetail(week)).toBeNull();
        expect(
            headingDetail({
                ...week,
                status: 'confirmed',
                answeredAt: '2026-12-07 09:05',
            }),
        ).toBeNull();
    });

    it('says why a week cannot be confirmed yet, and when it was disputed or is still going', () => {
        expect(headingDetail({ ...week, blocked: 'day_open' })).toContain(
            'cuando marque su salida',
        );
        expect(
            headingDetail({
                ...week,
                status: 'disputed',
                answeredAt: '2026-12-07 09:05',
            }),
        ).toContain('La objetó');
        expect(headingDetail({ ...week, status: 'open' })).toContain(
            'cuando termine el domingo',
        );
    });
});

describe('totalBreakdown, the line under the total of «Mi semana»', () => {
    it('puts ordinary, extra and each kind of extra on one line', () => {
        expect(totalBreakdown(week)).toBe(
            '8 h ordinarias · 2 h extra · 1 h dobles',
        );
    });

    it('says there are no hours in a week with none', () => {
        expect(
            totalBreakdown({
                ...week,
                days: [{ ...day, workedMinutes: 0 }],
            }),
        ).toBe('Sin horas trabajadas');
    });
});
