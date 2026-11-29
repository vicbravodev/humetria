import { describe, expect, it } from 'vite-plus/test';

import { noInvoiceText } from '@/lib/expenses/no-invoice';

describe('what the policy takes without invoice, in usted (C-17)', () => {
    const past = 'Si pasa de ahí, se marca como fuera de su política.';

    it('says the cap of each expense alone', () => {
        expect(
            noInvoiceText({
                perExpense: '1500.00',
                perRequest: null,
                left: null,
            }),
        ).toBe(
            'Su empresa acepta hasta $1,500.00 por gasto sin factura; si pasa de ahí, se marca como fuera de su política.',
        );
    });

    it('says both caps and what is left of the request', () => {
        expect(
            noInvoiceText({
                perExpense: '1500.00',
                perRequest: '2000.00',
                left: '1360.00',
            }),
        ).toBe(
            `Su empresa acepta hasta $1,500.00 por gasto sin factura y $2,000.00 por solicitud; le quedan $1,360.00. ${past}`,
        );
    });

    it('says the cap of the request alone, with nothing left once spent', () => {
        expect(
            noInvoiceText({
                perExpense: null,
                perRequest: '2000.00',
                left: '0.00',
            }),
        ).toBe(
            `Su empresa acepta hasta $2,000.00 sin factura por solicitud; le quedan $0.00. ${past}`,
        );
    });

    it('says nothing without either cap', () => {
        expect(
            noInvoiceText({ perExpense: null, perRequest: null, left: null }),
        ).toBeNull();
    });
});
