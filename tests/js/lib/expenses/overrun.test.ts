import { describe, expect, it } from 'vite-plus/test';

import {
    overrunsPolicy,
    restWithoutInvoice,
    usedWithoutInvoice,
} from '@/lib/expenses/overrun';
import type { PortalPolicy } from '@/types';

const POLICY: PortalPolicy = {
    caps: { hotel: '5000.00' },
    noInvoice: {
        perExpense: '1000.00',
        perRequest: '2000.00',
        left: '2000.00',
    },
};

const line = (
    amount: string,
    withoutInvoice = false,
    categoryId = 'hotel',
) => ({
    categoryId,
    amount,
    withoutInvoice,
});

describe('whether an expense as typed goes past the policy (C-17)', () => {
    it('goes past the cap of its category, never at it, typed with commas or not', () => {
        expect(overrunsPolicy(line('5,000.01'), POLICY, 0)).toBe(true);
        expect(overrunsPolicy(line('5000'), POLICY, 0)).toBe(false);
        expect(overrunsPolicy(line('9000', false, 'meals'), POLICY, 0)).toBe(
            false,
        );
    });

    it('goes past the cap of one without invoice only without invoice', () => {
        expect(overrunsPolicy(line('1000.01', true), POLICY, 0)).toBe(true);
        expect(overrunsPolicy(line('1000.01'), POLICY, 0)).toBe(false);
        expect(overrunsPolicy(line('1000', true), POLICY, 0)).toBe(false);
    });

    it('goes past the cap of the request with what it already has without invoice', () => {
        expect(overrunsPolicy(line('500', true), POLICY, 1_500_00)).toBe(false);
        expect(overrunsPolicy(line('500.01', true), POLICY, 1_500_00)).toBe(
            true,
        );
    });

    it('says nothing of an amount not typed yet, or without a policy', () => {
        expect(overrunsPolicy(line(''), POLICY, 0)).toBe(false);
        expect(
            overrunsPolicy(
                line('99999', true),
                { caps: {}, noInvoice: null },
                0,
            ),
        ).toBe(false);
    });

    it('reads what the request already has without invoice from what is left of its cap', () => {
        expect(usedWithoutInvoice(POLICY.noInvoice)).toBe(0);
        expect(
            usedWithoutInvoice({
                perExpense: null,
                perRequest: '2000.00',
                left: '640.00',
            }),
        ).toBe(1_360_00);
        expect(usedWithoutInvoice(null)).toBe(0);
    });

    it('counts, for a line of a new request, what the lines before it add up without invoice', () => {
        const lines = [
            { amount: '1,000.50', withoutInvoice: true },
            { amount: '700', withoutInvoice: false },
            { amount: 'nada', withoutInvoice: true },
            { amount: '300', withoutInvoice: true },
        ];

        expect(restWithoutInvoice(lines, 0)).toBe(0);
        expect(restWithoutInvoice(lines, 3)).toBe(1_000_50);
        expect(restWithoutInvoice(lines, 4)).toBe(1_300_50);
    });
});
