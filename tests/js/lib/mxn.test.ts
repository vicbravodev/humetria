import { describe, expect, it } from 'vite-plus/test';

import {
    centsOf,
    mxnText,
    mxnWithCode,
    withMxnAfterAmounts,
    withMxnCode,
} from '@/lib/mxn';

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

    it('writes a negative zero as zero, with no minus', () => {
        expect(mxnText(-0)).toBe('$0.00');
        expect(mxnWithCode(-0)).toBe('$0.00\u00A0MXN');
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

describe('centsOf', () => {
    it('reads the digits of a typed amount into whole cents, never through a float', () => {
        expect(centsOf('1500.5')).toBe(150_050);
        expect(centsOf('-4200.50')).toBe(-420_050);
        expect(centsOf(' 608 ')).toBe(60_800);
    });

    it('is null for what is not an amount with two decimals at most', () => {
        expect(centsOf('mil')).toBeNull();
        expect(centsOf('1e3')).toBeNull();
        expect(centsOf('608.555')).toBeNull();
        expect(centsOf('')).toBeNull();
    });
});

describe('withMxnAfterAmounts', () => {
    it('adds the code after each amount of a text the server wrote, and leaves the rest as it is', () => {
        expect(withMxnAfterAmounts('$500.00 al mes')).toBe(
            '$500.00\u00A0MXN al mes',
        );
        expect(
            withMxnAfterAmounts(
                '5 % sindicalizados · $1,250.50 al mes confianza',
            ),
        ).toBe('5 % sindicalizados · $1,250.50\u00A0MXN al mes confianza');
        expect(withMxnAfterAmounts('-$3.00 al mes')).toBe(
            '-$3.00\u00A0MXN al mes',
        );
        expect(withMxnAfterAmounts('5 %')).toBe('5 %');
    });
});
