import { describe, expect, it } from 'vite-plus/test';

import { leaveTrail } from '@/lib/leave/trail';

describe('leaveTrail', () => {
    it('opens with its group, Tiempo, and Vacaciones, then the page', () => {
        expect(leaveTrail('Resumen')).toEqual([
            { title: 'Tiempo' },
            { title: 'Vacaciones' },
            { title: 'Resumen' },
        ]);
    });

    it('keeps the links of the levels between, and the last one is plain', () => {
        expect(
            leaveTrail(
                { title: 'Saldos', href: '/admin/acme/vacations/balances' },
                'Sra. Sara Gutiérrez',
            ),
        ).toEqual([
            { title: 'Tiempo' },
            { title: 'Vacaciones' },
            { title: 'Saldos', href: '/admin/acme/vacations/balances' },
            { title: 'Sra. Sara Gutiérrez' },
        ]);
    });
});
