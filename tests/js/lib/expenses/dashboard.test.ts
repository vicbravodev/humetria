import { describe, expect, it } from 'vite-plus/test';

import {
    changeText,
    dashboardQuery,
    lineStatusLabel,
    monthShort,
    periodText,
    summaryDescription,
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

describe('the period of the dashboard, in words', () => {
    it('says a whole month by its name, and any other span by its days', () => {
        expect(periodText('2026-11-01', '2026-11-30')).toBe(
            'en noviembre de 2026',
        );
        expect(periodText('2027-02-01', '2027-02-28')).toBe(
            'en febrero de 2027',
        );
        expect(periodText('2026-11-01', '2026-11-15')).toBe(
            'del 1 al 15 de noviembre de 2026',
        );
        expect(periodText('2026-10-15', '2026-11-14')).toBe(
            'del 15 de octubre al 14 de noviembre de 2026',
        );
        expect(periodText('2026-11-03', '2026-11-03')).toBe(
            'el 3 de noviembre de 2026',
        );
    });
});

describe('the header of the Resumen', () => {
    it('says the period once there is something to show', () => {
        expect(
            summaryDescription(true, { from: '2026-11-01', to: '2026-11-30' }),
        ).toBe(
            'Lo que se aprobó y se comprobó en noviembre de 2026, por centro, área, persona, categoría y proyecto.',
        );
        expect(
            summaryDescription(false, { from: '2026-11-01', to: '2026-11-30' }),
        ).toBe(
            'Lo que se aprobó y se comprobó, por centro, área, persona, categoría y proyecto.',
        );
    });
});
