import { describe, expect, it } from 'vite-plus/test';

import { expensesTrail } from '@/lib/expenses/trail';

describe('expensesTrail', () => {
    it('opens with the family, links Gastos to its overview and ends on the page', () => {
        expect(expensesTrail('acme', 'Ajustes')).toEqual([
            { title: 'Pagos' },
            { title: 'Gastos', href: '/admin/acme/expenses' },
            { title: 'Ajustes' },
        ]);
    });
});
