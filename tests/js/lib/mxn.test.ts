import { describe, expect, it } from 'vite-plus/test';

import { mxnText, mxnWithCode, withMxnCode } from '@/lib/mxn';

describe('mxnText', () => {
    it('writes cents as a table cell: symbol, thousands commas and always two decimals', () => {
        expect(mxnText(0)).toBe('$0.00');
        expect(mxnText(5)).toBe('$0.05');
        expect(mxnText(796_828)).toBe('$7,968.28');
        expect(mxnText(123_456_789)).toBe('$1,234,567.89');
    });

    it('puts the minus before the symbol', () => {
        expect(mxnText(-420_050)).toBe('-$4,200.50');
        expect(mxnText(-5)).toBe('-$0.05');
    });
});

describe('mxnWithCode', () => {
    it('writes a loose amount with its code after a non-breaking space', () => {
        expect(mxnWithCode(1_284_000)).toBe('$12,840.00 MXN');
        expect(mxnWithCode(-123_450)).toBe('-$1,234.50 MXN');
    });
});

describe('withMxnCode', () => {
    it('adds the code to an amount the server already wrote, and leaves a missing one as a dash', () => {
        expect(withMxnCode('$4,900.00')).toBe('$4,900.00\u00A0MXN');
        expect(withMxnCode(null)).toBe('—');
    });
});
