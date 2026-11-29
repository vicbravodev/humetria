import { describe, expect, it } from 'vite-plus/test';

import {
    rangeText,
    reasonText,
    requisitionQuery,
    waitText,
} from '@/lib/recruitment/requisitions';

describe('requisitionQuery', () => {
    it('leaves out the default tab and an empty search', () => {
        expect(requisitionQuery({ q: '', tab: 'pending' })).toEqual({});
        expect(requisitionQuery({ q: 'almacén', tab: 'all' })).toEqual({
            q: 'almacén',
            tab: 'all',
        });
    });
});

describe('rangeText', () => {
    it('says the range with its unit', () => {
        expect(
            rangeText({ min: 1_050_000, max: 1_200_000, unit: 'MONTH' }),
        ).toBe('$10,500.00 a $12,000.00 al mes');
        expect(rangeText({ min: 50_000, max: 50_000, unit: 'DAY' })).toBe(
            '$500.00 al día',
        );
        expect(rangeText({ min: 50_000, max: 60_000, unit: null })).toBe(
            '$500.00 a $600.00',
        );
    });

    it('says when there is none', () => {
        expect(rangeText({ min: null, max: 60_000, unit: 'MONTH' })).toBe(
            'Sin rango',
        );
    });
});

describe('waitText', () => {
    it('counts the days in words', () => {
        expect(waitText(0)).toBe('Hoy');
        expect(waitText(1)).toBe('Ayer');
        expect(waitText(6)).toBe('Hace 6 días');
    });
});

describe('reasonText', () => {
    it('says why it was asked', () => {
        expect(reasonText({ reason: 'new', replaces: null })).toBe('Nueva');
        expect(reasonText({ reason: 'replacement', replaces: null })).toBe(
            'Reemplazo',
        );
        expect(
            reasonText({ reason: 'replacement', replaces: 'Martha Ríos' }),
        ).toBe('Reemplazo de Martha Ríos');
    });
});
