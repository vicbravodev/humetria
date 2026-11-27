import { describe, expect, it } from 'vite-plus/test';

import {
    dashboardQuery,
    lineStatusLabel,
    nonDeductibleText,
} from '@/lib/expenses/dashboard';

const MONTH = {
    from: '2026-11-01',
    to: '2026-11-30',
    center: null,
    area: null,
    person: null,
    category: null,
    project: null,
};

describe('the dashboard of Gastos', () => {
    it('keeps in the address the period and only the filters chosen', () => {
        expect(dashboardQuery(MONTH)).toEqual({
            from: '2026-11-01',
            to: '2026-11-30',
        });
        expect(
            dashboardQuery({
                ...MONTH,
                center: { value: 'c1', label: 'Planta Norte' },
                area: { value: 'a1', label: 'Ventas' },
                person: { value: 'p1', label: 'Ana' },
                category: 'k1',
                project: 'j1',
            }),
        ).toEqual({
            from: '2026-11-01',
            to: '2026-11-30',
            center: 'c1',
            area: 'a1',
            person: 'p1',
            category: 'k1',
            project: 'j1',
        });
    });

    it('says where a line stands with accounting', () => {
        expect(lineStatusLabel('pending')).toBe('Por revisar');
        expect(lineStatusLabel('accepted')).toBe('Aceptado');
        expect(lineStatusLabel('rejected')).toBe('Rechazado');
    });

    it('says how much of what was proven is not deductible, and nothing of nothing', () => {
        expect(nonDeductibleText(29)).toBe('29 % no deducible');
        expect(nonDeductibleText(null)).toBe('Nada comprobado aún');
    });
});
