import { describe, expect, it } from 'vitest';
import { curpHint, maskedCurp, withoutCurpText } from '@/lib/employee-curp';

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

describe('withoutCurpText', () => {
    it('says how many lack it, why and by when, and how to see them', () => {
        expect(
            withoutCurpText(62, { day: '2027-05-01', daysLeft: 136 }),
        ).toEqual({
            fact: 'A 62 personas les falta la CURP.',
            why: 'El registro de jornada que entregas a la autoridad la pide para cada persona (Disposición Cuarta, fr. III); tu empresa debe tenerlo completo antes del 1 de mayo de 2027 · quedan 136 días.',
            action: 'Ver a las 62',
        });
    });

    it('speaks of one person, of the last day, of a day gone by and of a company with no day', () => {
        expect(withoutCurpText(1, { day: '2030-01-01', daysLeft: 1 })).toEqual({
            fact: 'A 1 persona le falta la CURP.',
            why: 'El registro de jornada que entregas a la autoridad la pide para cada persona (Disposición Cuarta, fr. III); tu empresa debe tenerlo completo antes del 1 de enero de 2030 · queda 1 día.',
            action: 'Ver quién es',
        });
        expect(withoutCurpText(3, { day: '2027-05-01', daysLeft: 0 }).why).toBe(
            'El registro de jornada que entregas a la autoridad la pide para cada persona (Disposición Cuarta, fr. III) desde el 1 de mayo de 2027.',
        );
        expect(withoutCurpText(3, null).why).toBe(
            'El registro de jornada que entregas a la autoridad la pide para cada persona (Disposición Cuarta, fr. III).',
        );
    });
});
