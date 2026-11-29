import { describe, expect, it } from 'vite-plus/test';

import {
    companyPaid,
    PAID_WITH_CHOICES,
    paidWithPolicy,
    paidWithText,
} from '@/lib/expenses/paid-with';

describe('how what was spent was paid (C-27)', () => {
    it('offers the person their money or the advance first, then the company card and wallet, in short names that fit a phone, each with what it means, in usted', () => {
        expect(PAID_WITH_CHOICES).toEqual([
            {
                value: 'own',
                label: 'Su dinero',
                help: 'Su dinero o el anticipo: suba su factura o la foto del ticket.',
            },
            {
                value: 'company_card',
                label: 'Tarjeta',
                help: 'Tarjeta de la empresa: suba la factura a nombre de la empresa.',
            },
            {
                value: 'company_wallet',
                label: 'Monedero',
                help: 'Monedero de la empresa: basta con la foto del ticket.',
            },
        ]);
    });

    it('tells accounting how it was paid, the wallet to reconcile with its statement', () => {
        expect(paidWithText('own')).toBe('Su dinero o el anticipo');
        expect(paidWithText('company_card')).toBe('Tarjeta de la empresa');
        expect(paidWithText('company_wallet')).toBe(
            'Monedero de la empresa: concíliese con el estado de cuenta',
        );
    });

    it('never holds what the wallet paid to the caps without invoice, and keeps the caps of each category', () => {
        const policy = {
            caps: { hotel: '1500.00' },
            noInvoice: { perExpense: '500.00', perRequest: null, left: null },
        };

        expect(paidWithPolicy(policy, 'company_wallet')).toEqual({
            caps: { hotel: '1500.00' },
            noInvoice: null,
        });
        expect(paidWithPolicy(policy, 'own')).toBe(policy);
        expect(paidWithPolicy(policy, 'company_card')).toBe(policy);
    });

    it('tells the person only what the company paid, never their own', () => {
        expect(companyPaid('own')).toBeNull();
        expect(companyPaid('company_card')).toBe('Tarjeta de la empresa');
        expect(companyPaid('company_wallet')).toBe('Monedero de la empresa');
    });
});
