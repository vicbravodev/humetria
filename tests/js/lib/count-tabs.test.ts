import { describe, expect, it } from 'vite-plus/test';
import { splitByAction, tabAfterKey } from '@/lib/count-tabs';

const tab = (
    label: string,
    count: number | undefined,
    extra: { active?: boolean; needsAction?: boolean } = {},
) => ({ label, count, active: false, ...extra });

describe('splitByAction', () => {
    it('puts what asks for action first, keeping the order within each group', () => {
        const { shown } = splitByAction([
            tab('Todas', 40),
            tab('Aprobadas', 30),
            tab('Pendientes', 4, { needsAction: true }),
            tab('Por vencer', 2, { needsAction: true }),
        ]);

        expect(shown.map((item) => item.label)).toEqual([
            'Pendientes',
            'Por vencer',
            'Todas',
            'Aprobadas',
        ]);
    });

    it('does not draw a tab of zero: it goes to the other filters', () => {
        const { shown, hidden } = splitByAction([
            tab('Pendientes', 0, { needsAction: true }),
            tab('Todas', 40),
            tab('Rechazadas', 0),
        ]);

        expect(shown.map((item) => item.label)).toEqual(['Todas']);
        expect(hidden.map((item) => item.label)).toEqual([
            'Pendientes',
            'Rechazadas',
        ]);
    });

    it('keeps the open tab even when it holds none, so the view never vanishes', () => {
        const { shown, hidden } = splitByAction([
            tab('Todas', 40),
            tab('Rechazadas', 0, { active: true }),
        ]);

        expect(shown.map((item) => item.label)).toEqual([
            'Todas',
            'Rechazadas',
        ]);
        expect(hidden).toEqual([]);
    });

    it('draws a tab without a count (a form, a document)', () => {
        expect(splitByAction([tab('Ajustes', undefined)]).shown).toHaveLength(
            1,
        );
    });
});

describe('tabAfterKey', () => {
    it('moves along a row of views with the arrows, wrapping around', () => {
        expect(tabAfterKey('ArrowRight', 0, 3)).toBe(1);
        expect(tabAfterKey('ArrowRight', 2, 3)).toBe(0);
        expect(tabAfterKey('ArrowLeft', 0, 3)).toBe(2);
        expect(tabAfterKey('ArrowLeft', 2, 3)).toBe(1);
    });

    it('jumps to the first and the last with Home and End', () => {
        expect(tabAfterKey('Home', 2, 4)).toBe(0);
        expect(tabAfterKey('End', 0, 4)).toBe(3);
    });

    it('leaves any other key, the vertical arrows included, to the page', () => {
        expect(tabAfterKey('ArrowDown', 1, 3)).toBeNull();
        expect(tabAfterKey('Enter', 1, 3)).toBeNull();
        expect(tabAfterKey('a', 1, 3)).toBeNull();
    });
});
