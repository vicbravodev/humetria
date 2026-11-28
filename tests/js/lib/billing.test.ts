import { describe, expect, it } from 'vitest';
import {
    accountsQuery,
    accountsSummary,
    chargeAction,
    figureHints,
} from '@/lib/billing';
import type { AccountChargeRow, AccountSummary } from '@/types';

describe('accountsSummary', () => {
    it('says how many accounts there are, or that there are none', () => {
        expect(accountsSummary(0)).toBe('Aún no hay cuentas');
        expect(accountsSummary(1)).toBe('1 cuenta');
        expect(accountsSummary(12)).toBe('12 cuentas');
    });
});

describe('accountsQuery', () => {
    it('keeps nothing of the defaults in the address', () => {
        expect(accountsQuery({ q: '', kind: 'all' })).toEqual({});
        expect(accountsQuery({ q: '   ', kind: 'all' })).toEqual({});
    });

    it('carries the trimmed search and the kind that is not all', () => {
        expect(accountsQuery({ q: ' acme ', kind: 'consultant' })).toEqual({
            q: 'acme',
            kind: 'consultant',
        });
        expect(accountsQuery({ q: '', kind: 'direct' })).toEqual({
            kind: 'direct',
        });
    });
});

describe('figureHints', () => {
    const summary = (
        overrides: Partial<AccountSummary> = {},
    ): AccountSummary => ({
        companies: 5,
        with_plan: 5,
        without_plan: 0,
        subtotal: '$19,950.00',
        vat: '$3,192.00',
        total: '$23,142.00',
        requiring_quotation: 0,
        next_renewal: '1 ene 2027',
        discount: null,
        ...overrides,
    });

    it('says all have a plan, and the VAT, when there is nothing missing', () => {
        expect(figureHints(summary())).toEqual({
            companies: 'Todas con plan',
            subtotal: undefined,
            total: '$3,192.00\u00A0MXN de IVA',
        });
    });

    it('says how many lack a plan and how many need a quotation, and no VAT without a total', () => {
        expect(
            figureHints(
                summary({
                    without_plan: 2,
                    requiring_quotation: 1,
                    vat: null,
                    total: null,
                }),
            ),
        ).toEqual({
            companies: '2 sin plan asignado',
            subtotal: '1 empresa requiere cotización',
            total: undefined,
        });
        expect(figureHints(summary({ requiring_quotation: 3 })).subtotal).toBe(
            '3 empresas requieren cotización',
        );
    });
});

const charge: AccountChargeRow = {
    id: 'c1',
    company_id: 't1',
    trade_name: 'Acme',
    kind: 'recurring',
    kind_label: 'Recurrente',
    description: 'Acompañamiento',
    scope: 'Toda la empresa',
    amount: '$1,500.00',
    charge_on: '1 nov 2026',
    ends_on: null,
    approved_by: 'Victor',
    billed: false,
};

describe('chargeAction', () => {
    it('ends a recurring charge that has no last day', () => {
        expect(chargeAction(charge)?.kind).toBe('end');
        expect(chargeAction(charge)?.button).toBe('Terminar');
    });

    it('offers nothing for a recurring charge that already ends', () => {
        expect(chargeAction({ ...charge, ends_on: '31 dic 2026' })).toBeNull();
    });

    it('removes a one-time charge nobody billed, and offers nothing once it is billed', () => {
        const once: AccountChargeRow = { ...charge, kind: 'one_time' };

        expect(chargeAction(once)?.kind).toBe('remove');
        expect(chargeAction(once)?.submit).toBe('Quitar cargo');
        expect(chargeAction({ ...once, billed: true })).toBeNull();
    });
});
