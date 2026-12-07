import { describe, expect, it } from 'vitest';
import {
    confirmationBadge,
    dayHours,
    dayTimes,
    endText,
    evidenceDots,
    reportQuery,
    reviewText,
    shortenedPeriod,
    summaryHint,
    isAwayOnly,
} from '@/lib/attendance/report';
import type { ReportDay } from '@/types';

const voided = {
    change: 'Marca anulada: inicio 08:00',
    requested: false,
    reason: 'error',
};

const day = (overrides: Partial<ReportDay> = {}): ReportDay => ({
    date: '2027-01-26',
    start: '08:00',
    end: '16:00',
    endDate: '2027-01-26',
    breakMinutes: 0,
    workedMinutes: 480,
    ordinaryMinutes: 480,
    doubleMinutes: 0,
    tripleMinutes: 0,
    restDayMinutes: 0,
    evidence: 'Fuerte',
    corrections: [],
    confirmation: 'sin confirmar',
    flags: [],
    ...overrides,
});

describe('reportQuery', () => {
    it('sends the center, the period and only a search that has text', () => {
        expect(
            reportQuery({
                center: 'c-1',
                from: '2027-01-25',
                to: '2027-01-31',
                q: '  ',
            }),
        ).toEqual({ center: 'c-1', from: '2027-01-25', to: '2027-01-31' });
        expect(
            reportQuery({ center: '', from: '', to: '', q: ' Ana ' }),
        ).toEqual({ q: 'Ana' });
    });
});

describe('reportQuery with a filter', () => {
    it('sends which people to list only when it is not «all»', () => {
        const base = { center: 'c-1', from: '', to: '', q: '' };

        expect(reportQuery({ ...base, show: 'flagged' })).toEqual({
            center: 'c-1',
            show: 'flagged',
        });
        expect(reportQuery({ ...base, show: 'unconfirmed' })).toEqual({
            center: 'c-1',
            show: 'unconfirmed',
        });
        expect(reportQuery({ ...base, show: 'all' })).toEqual({
            center: 'c-1',
        });
    });
});

describe('confirmationBadge', () => {
    it('says where the week of the day stands; silence is not conformity', () => {
        expect(confirmationBadge('confirmado')).toEqual({
            label: 'Confirmada',
            variant: 'success',
        });
        expect(confirmationBadge('objetada')).toEqual({
            label: 'Objetada',
            variant: 'destructive',
        });
        expect(confirmationBadge('sin confirmar')).toEqual({
            label: 'Sin confirmar',
            variant: 'warning',
        });
    });

    it('has no chip for a day away whose week nobody had to answer', () => {
        expect(confirmationBadge('')).toBeNull();
    });
});

describe('dayTimes', () => {
    it('gives the start and the end, a dash for a missing start', () => {
        expect(dayTimes(day())).toBe('08:00 – 16:00');
        expect(dayTimes(day({ start: null }))).toBe('— – 16:00');
        expect(dayTimes(day({ end: null, endDate: null }))).toBe(
            '08:00 – sin fin',
        );
    });

    it('gives only a dash for a day away with no marks', () => {
        expect(
            dayTimes(
                day({
                    start: null,
                    end: null,
                    endDate: null,
                    marks: [],
                    absence: 'vacation',
                }),
            ),
        ).toBe('—');
    });

    it('keeps the dash and «sin fin» of a day whose marks were all voided', () => {
        expect(
            dayTimes(
                day({
                    start: null,
                    end: null,
                    endDate: null,
                    marks: [],
                    absence: 'vacation',
                    corrections: [voided],
                }),
            ),
        ).toBe('— – sin fin');
    });
});

describe('endText', () => {
    it('gives the end, says when it is the next day, and «sin fin» with none', () => {
        expect(endText(day())).toBe('16:00');
        expect(endText(day({ end: '06:00', endDate: '2027-01-27' }))).toBe(
            '06:00 (día siguiente)',
        );
        expect(endText(day({ end: null, endDate: null }))).toBe('sin fin');
    });
});

describe('dayHours', () => {
    it('splits the day as the law pays it, only what it has', () => {
        expect(dayHours(day())).toBe('8 h');
        expect(
            dayHours(
                day({
                    ordinaryMinutes: 480,
                    doubleMinutes: 60,
                    tripleMinutes: 30,
                }),
            ),
        ).toBe('8 h · 1 h doble · 30 min triple');
        expect(dayHours(day({ ordinaryMinutes: 0, restDayMinutes: 480 }))).toBe(
            '8 h en descanso',
        );
        expect(dayHours(day({ ordinaryMinutes: 0, workedMinutes: 0 }))).toBe(
            'Sin horas',
        );
    });
});

describe('summaryHint', () => {
    it('counts the people and their days', () => {
        expect(summaryHint(1, 1)).toBe('1 persona · 1 día');
        expect(summaryHint(3, 12)).toBe('3 personas · 12 días');
    });
});

describe('evidenceDots', () => {
    it('gives a strong mark three dots, a medium one two and the rest one', () => {
        expect(evidenceDots('Fuerte')).toBe(3);
        expect(evidenceDots('Media')).toBe(2);
        expect(evidenceDots('Básica')).toBe(1);
        expect(evidenceDots('Corregida')).toBe(1);
        expect(evidenceDots('otra')).toBe(1);
    });
});

describe('shortenedPeriod', () => {
    it('keeps the first day and ends so that the period has the days the screen shows', () => {
        expect(shortenedPeriod('2026-08-01', 93)).toBe('2026-11-01');
        expect(shortenedPeriod('2026-08-01', 1)).toBe('2026-08-01');
        expect(shortenedPeriod('2027-12-20', 14)).toBe('2028-01-02');
    });
});

describe('reviewText', () => {
    it('says who verified the mark of that time and when', () => {
        expect(
            reviewText({
                time: '08:00',
                decision: 'verified',
                reviewer: 'Rosa Revisora',
                reviewedAt: '2027-01-06 10:30',
            }),
        ).toBe(
            'Marca sin conexión de las 08:00: verificada por Rosa Revisora el 2027-01-06 10:30',
        );
    });

    it('says who judged it incorrect, and that it was corrected', () => {
        expect(
            reviewText({
                time: '16:00',
                decision: 'incorrect',
                reviewer: 'Persona de RH (ya no tiene acceso)',
                reviewedAt: '2027-01-07 01:05',
            }),
        ).toBe(
            'Marca sin conexión de las 16:00: declarada incorrecta y corregida por Persona de RH (ya no tiene acceso) el 2027-01-07 01:05',
        );
    });
});

describe('a day away with nothing else to tell', () => {
    const day = {
        absence: 'vacation' as const,
        marks: [],
        corrections: [],
        flags: [],
    };

    it('is one with an absence and no mark, correction nor warning', () => {
        expect(isAwayOnly(day)).toBe(true);
    });

    it('is not one with something to read, nor one without an absence', () => {
        expect(isAwayOnly({ ...day, absence: null })).toBe(false);
        expect(isAwayOnly({ ...day, corrections: [voided] })).toBe(false);
        expect(isAwayOnly({ ...day, flags: ['Sin marca de fin'] })).toBe(false);
    });
});
