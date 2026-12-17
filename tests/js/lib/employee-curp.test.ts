import { describe, expect, it } from 'vitest';
import { curpHint, maskedCurp } from '@/lib/employee-curp';

describe('curpHint', () => {
    it('says the record for the authority asks for it, and since when for a company with a date', () => {
        expect(curpHint({ day: '2027-05-01', daysLeft: 136 })).toBe(
            'El registro de jornada que entregas a la autoridad la pide (Disposición Cuarta, fr. III) desde el 1 de mayo de 2027.',
        );
        expect(curpHint(null)).toBe(
            'El registro de jornada que entregas a la autoridad la pide (Disposición Cuarta, fr. III).',
        );
    });
});

describe('maskedCurp', () => {
    it('hides all but the last four characters, as the CURP is 18 long', () => {
        expect(maskedCurp('RC04')).toBe('••••••••••••••RC04');
    });
});
