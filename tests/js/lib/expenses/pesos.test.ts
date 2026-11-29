import { describe, expect, it } from 'vite-plus/test';

import { pesosText, pesosWithCode } from '@/lib/expenses/pesos';

describe('pesosText', () => {
    it('writes an amount of the form with its sign, thousands commas and two decimals', () => {
        expect(pesosText('1500.5')).toBe('$1,500.50');
        expect(pesosText('300.00')).toBe('$300.00');
    });

    it('puts the minus of a negative amount before the symbol', () => {
        expect(pesosText('-4200.50')).toBe('-$4,200.50');
    });

    it('leaves as it came what is not an amount', () => {
        expect(pesosText('mil')).toBe('$mil');
    });
});

describe('pesosWithCode', () => {
    it('writes a loose amount with its code after a non-breaking space', () => {
        expect(pesosWithCode('12840')).toBe('$12,840.00 MXN');
        expect(pesosWithCode('-0.05')).toBe('-$0.05 MXN');
    });
});
