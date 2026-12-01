import { describe, expect, it } from 'vitest';
import { dayDelta, startDateConsequence } from '@/lib/leave/start-date';

/** A period that moves from one year of service to another, and from one number of days to another. */
const period = (
    [fromYears, toYears]: [number, number],
    [fromDays, toDays]: [number, number],
) => ({
    anniversaryOn: '2025-06-01',
    fromYears,
    toYears,
    fromDays,
    toDays,
});

describe('dayDelta', () => {
    it('signs what a period gains or loses, and says nothing when it stays', () => {
        expect(dayDelta(20, 22)).toBe('+2');
        expect(dayDelta(20, 18)).toBe('−2');
        expect(dayDelta(22, 22)).toBeNull();
    });
});

describe('startDateConsequence', () => {
    it('says what each moved period does, then what else confirming does', () => {
        expect(
            startDateConsequence([
                period([5, 6], [20, 22]),
                period([7, 7], [22, 22]),
            ]),
        ).toBe(
            'El periodo del 1 de junio de 2025 pasa del año 5 al 6 y suma 2 días. La diferencia queda como un ajuste a tu nombre y su constancia se emite de nuevo para que la firme. Queda en la bitácora.',
        );
    });

    it('takes days off in singular, and names the year alone when the days stay', () => {
        expect(startDateConsequence([period([5, 4], [20, 19])])).toContain(
            'pasa del año 5 al 4 y resta 1 día.',
        );
        expect(startDateConsequence([period([5, 6], [20, 20])])).toContain(
            'pasa del año 5 al 6. La diferencia',
        );
    });

    it('says no period changes year when none moves', () => {
        expect(startDateConsequence([period([7, 7], [22, 22])])).toBe(
            'Ningún periodo cambia de año. Queda en la bitácora.',
        );
        expect(startDateConsequence([])).toBe(
            'Ningún periodo cambia de año. Queda en la bitácora.',
        );
    });
});
