import { describe, expect, it } from 'vite-plus/test';

import { pesosText } from '@/lib/expenses/pesos';

describe('pesosText', () => {
    it('writes an amount of the form with its sign, thousands commas and two decimals', () => {
        expect(pesosText('1500.5')).toBe('$1,500.50');
        expect(pesosText('300.00')).toBe('$300.00');
    });

    it('leaves as it came what is not an amount', () => {
        expect(pesosText('mil')).toBe('$mil');
    });
});
