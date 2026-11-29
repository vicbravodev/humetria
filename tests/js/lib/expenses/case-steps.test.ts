import { describe, expect, it } from 'vite-plus/test';

import {
    caseSteps,
    leftoverSteps,
    overdueSteps,
    shortfallSteps,
} from '@/lib/expenses/case';
import { ADVANCE, SHORTFALL } from '../../support/expense-case';

describe('what follows on a case', () => {
    it('follows the reimbursement of what was missing to whoever has it', () => {
        expect(shortfallSteps(ADVANCE, SHORTFALL)).toEqual([
            {
                title: 'Anticipo cerrado',
                meta: '8 dic 2026 · contabilidad aceptó el último comprobante',
                state: 'done',
            },
            {
                title: 'Reembolso de $820.00 creado',
                meta: '8 dic 2026 · automático, ligado a este anticipo',
                state: 'done',
            },
            {
                title: 'Con su jefe, Beto Ruiz',
                meta: 'Desde el 8 dic 2026 · si no contesta en 3 días hábiles, sube al siguiente',
                state: 'now',
            },
            {
                title: 'Contabilidad lo paga',
                meta: 'Lo marcará como pagado cuando haga la transferencia',
                state: 'next',
            },
        ]);
    });

    it('says the business days of the rule before it goes up, one in the singular, nothing without them', () => {
        expect(
            shortfallSteps(ADVANCE, { ...SHORTFALL, escalationDays: 1 })[2]
                ?.meta,
        ).toBe(
            'Desde el 8 dic 2026 · si no contesta en 1 día hábil, sube al siguiente',
        );
        expect(
            shortfallSteps(ADVANCE, { ...SHORTFALL, escalationDays: null })[2]
                ?.meta,
        ).toBe('Desde el 8 dic 2026');
    });

    it('names the level above the first, and the managers when nobody is named', () => {
        expect(
            shortfallSteps(ADVANCE, {
                ...SHORTFALL,
                approver: 'Laura Peña',
                level: 2,
                levels: 2,
            })[2]?.title,
        ).toBe('Con Laura Peña, nivel 2 de 2');
        expect(
            shortfallSteps(ADVANCE, { ...SHORTFALL, approver: null })[2]?.title,
        ).toBe('Con sus jefes');
    });

    it('goes on to accounting once approved, done once paid, and stops where it was rejected', () => {
        const approved = shortfallSteps(ADVANCE, {
            ...SHORTFALL,
            status: 'approved',
            approver: null,
        });
        expect(approved.slice(2)).toEqual([
            { title: 'Aprobado', meta: null, state: 'done' },
            {
                title: 'Contabilidad lo paga',
                meta: 'Lo marcará como pagado cuando haga la transferencia',
                state: 'now',
            },
        ]);
        expect(
            shortfallSteps(ADVANCE, {
                ...SHORTFALL,
                status: 'settled',
                settledOn: '2026-12-10',
            })[3],
        ).toEqual({
            title: 'Pagado',
            meta: '10 dic 2026 · contabilidad lo marcó',
            state: 'done',
        });
        expect(
            shortfallSteps(
                { ...ADVANCE, settledOn: null },
                {
                    ...SHORTFALL,
                    status: 'rejected',
                    statusLabel: 'Rechazada',
                },
            ).slice(0, 1),
        ).toEqual([
            {
                title: 'Anticipo cerrado',
                meta: 'contabilidad aceptó el último comprobante',
                state: 'done',
            },
        ]);
        expect(
            shortfallSteps(ADVANCE, {
                ...SHORTFALL,
                status: 'rejected',
                statusLabel: 'Rechazada',
            }).slice(2),
        ).toEqual([{ title: 'Rechazada', meta: null, state: 'now' }]);
    });
});

describe('what follows once something was left over or the day went by', () => {
    it('waits for accounting to confirm what was left over, then is settled', () => {
        const waiting = { ...ADVANCE, status: 'approved' as const };

        expect(leftoverSteps(waiting).map((step) => step.state)).toEqual([
            'done',
            'now',
            'next',
        ]);
        expect(leftoverSteps(waiting)[1]?.title).toBe(
            'Contabilidad confirma que lo recibió',
        );
        expect(leftoverSteps(ADVANCE)).toEqual([
            { title: 'Todo comprobado y aceptado', meta: null, state: 'done' },
            {
                title: 'Contabilidad confirmó que lo recibió',
                meta: null,
                state: 'done',
            },
            {
                title: 'Liquidado',
                meta: '8 dic 2026 · anticipo cerrado',
                state: 'done',
            },
        ]);
    });

    it('waits for accounting to record how an overdue advance was resolved, then is settled', () => {
        const overdue = {
            ...ADVANCE,
            status: 'released' as const,
            overdue: true,
        };

        expect(overdueSteps(overdue)).toEqual([
            {
                title: 'Venció el plazo para comprobar',
                meta: 'Era el 11 dic 2026',
                state: 'done',
            },
            {
                title: 'Contabilidad registra cómo se resolvió',
                meta: 'Devolución, descuento por nómina o ingreso de la persona',
                state: 'now',
            },
            { title: 'Liquidado', meta: null, state: 'next' },
        ]);
        expect(
            overdueSteps({
                ...ADVANCE,
                overdueResolution: 'Descuento por nómina',
            }).slice(1),
        ).toEqual([
            {
                title: 'Se resolvió: Descuento por nómina',
                meta: null,
                state: 'done',
            },
            {
                title: 'Liquidado',
                meta: '8 dic 2026 · anticipo cerrado',
                state: 'done',
            },
        ]);
        expect(
            overdueSteps({ ...overdue, proofDueOn: null })[0]?.meta,
        ).toBeNull();
    });
});

describe('the steps of each case', () => {
    it('follows the reimbursement, the return or the resolution, and none for an advance that came out even', () => {
        const shortfall = { ...ADVANCE, shortfall: SHORTFALL };
        const leftover = { ...ADVANCE, returned: '66.80' };
        const overdue = {
            ...ADVANCE,
            overdueResolution: 'Descuento por nómina',
        };

        expect(caseSteps(shortfall)).toEqual(
            shortfallSteps(shortfall, SHORTFALL),
        );
        expect(caseSteps(leftover)).toEqual(leftoverSteps(leftover));
        expect(caseSteps(overdue)).toEqual(overdueSteps(overdue));
        expect(caseSteps(ADVANCE)).toEqual([]);
    });
});
