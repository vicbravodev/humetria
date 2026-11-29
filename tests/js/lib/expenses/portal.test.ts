import { describe, expect, it } from 'vite-plus/test';

import { attentionTitle, dueLabel } from '@/lib/expenses/portal';
import type { PortalExpenseAttention } from '@/types';

const ITEM: PortalExpenseAttention = {
    id: 'r1',
    kind: 'prove',
    reason: 'Expo Monterrey',
    startsOn: '2026-11-09',
    endsOn: '2026-11-11',
    released: '12000.00',
    proven: '7968.28',
    proofDueOn: '2026-11-18',
    rejected: 0,
    owed: null,
};

describe('how long the person has to prove an advance', () => {
    it('counts the days left, one in the singular, today, and once it went by the day it was', () => {
        expect(dueLabel('2026-11-14', '2026-11-18')).toBe('Faltan 4 días');
        expect(dueLabel('2026-11-17', '2026-11-18')).toBe('Falta 1 día');
        expect(dueLabel('2026-11-18', '2026-11-18')).toBe('Vence hoy');
        expect(dueLabel('2026-11-19', '2026-11-18')).toBe(
            'Venció el 18 nov 2026',
        );
    });

    it('counts across a month and a change of hour', () => {
        expect(dueLabel('2026-10-31', '2026-11-02')).toBe('Faltan 2 días');
    });
});

describe('what waits on the person, said as what to do', () => {
    it('names each thing by what the person does next', () => {
        expect(attentionTitle(ITEM)).toBe('Comprobar anticipo');
        expect(attentionTitle({ ...ITEM, kind: 'overdue' })).toBe(
            'Su plazo venció',
        );
        expect(attentionTitle({ ...ITEM, kind: 'fix', rejected: 1 })).toBe(
            'Corrija 1 comprobante',
        );
        expect(attentionTitle({ ...ITEM, kind: 'fix', rejected: 3 })).toBe(
            'Corrija 3 comprobantes',
        );
        expect(
            attentionTitle({ ...ITEM, kind: 'return', owed: '800.00' }),
        ).toBe('Devuelva $800.00');
    });
});
