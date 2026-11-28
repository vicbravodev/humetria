import { describe, expect, it } from 'vite-plus/test';

import { delayLabel, monthsLabel } from '@/lib/recruitment/settings-labels';

describe('the periods of Reclutamiento as RH reads them', () => {
    it('says whole years in years and the rest in months', () => {
        expect(monthsLabel(1)).toBe('1 mes');
        expect(monthsLabel(6)).toBe('6 meses');
        expect(monthsLabel(12)).toBe('1 año');
        expect(monthsLabel(18)).toBe('18 meses');
        expect(monthsLabel(24)).toBe('2 años');
    });

    it('says when the rejection email leaves', () => {
        expect(delayLabel(0)).toBe('Al momento');
        expect(delayLabel(1)).toBe('1 hora después');
        expect(delayLabel(24)).toBe('24 horas después');
    });
});
