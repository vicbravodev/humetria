import { describe, expect, it } from 'vite-plus/test';

import {
    changeText,
    dashboardQuery,
    lineStatusLabel,
    monthShort,
    provenText,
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
});

describe('monthShort', () => {
    it('names a month short, as the panel writes it', () => {
        expect(monthShort('2026-10')).toBe('oct.');
        expect(monthShort('2026-01')).toBe('ene.');
        expect(monthShort('2026-09')).toBe('sept.');
        // Not a month: as it came.
        expect(monthShort('2026-13')).toBe('2026-13');
    });
});

describe('changeText', () => {
    it('says up or down against the month before, in percent or in how many', () => {
        expect(changeText(12, '2026-10', '%')).toBe('↑ 12 % vs. oct.');
        expect(changeText(-25, '2026-10', '%')).toBe('↓ 25 % vs. oct.');
        expect(changeText(-2, '2026-10', '')).toBe('↓ 2 vs. oct.');
        expect(changeText(1, '2026-10', '')).toBe('↑ 1 vs. oct.');
    });

    it('says when nothing moved, and nothing when there is nothing to compare', () => {
        expect(changeText(0, '2026-10', '%')).toBe('Igual que oct.');
        expect(changeText(null, '2026-10', '%')).toBeNull();
    });
});

describe('provenText', () => {
    it('says how much of what was approved was proven, and how much of it is deductible', () => {
        expect(provenText(82, 18)).toBe('82 % de lo aprobado · 82 % deducible');
    });

    it('leaves out the part it cannot say', () => {
        expect(provenText(null, 0)).toBe('100 % deducible');
        expect(provenText(40, null)).toBe(
            '40 % de lo aprobado · Nada comprobado aún',
        );
        expect(provenText(null, null)).toBe('Nada comprobado aún');
    });
});
