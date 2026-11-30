import { describe, expect, it } from 'vite-plus/test';

import {
    caseFigures,
    expenseCase,
    firstName,
    overCapNotes,
    spentByCategory,
} from '@/lib/expenses/case';
import { ADVANCE, SHORTFALL, line } from '../../support/expense-case';

describe('the case an advance is', () => {
    it('is the reimbursement of what it did not cover once settled with one', () => {
        expect(expenseCase({ ...ADVANCE, shortfall: SHORTFALL })).toBe(
            'shortfall',
        );
    });

    it('is what was left over while it waits for its return, and once returned', () => {
        expect(
            expenseCase({
                ...ADVANCE,
                status: 'approved',
                owed: '66.80',
                settledOn: null,
            }),
        ).toBe('leftover');
        expect(expenseCase({ ...ADVANCE, returned: '66.80' })).toBe('leftover');
        expect(expenseCase({ ...ADVANCE, returned: '0.00' })).toBeNull();
    });

    it('is overdue before anything else, resolved or not', () => {
        expect(
            expenseCase({
                ...ADVANCE,
                status: 'released',
                overdue: true,
                shortfall: null,
            }),
        ).toBe('overdue');
        expect(
            expenseCase({
                ...ADVANCE,
                overdueResolution: 'Devolvió lo que no comprobó',
                returned: '2100.00',
            }),
        ).toBe('overdue');
    });

    it('is none for a reimbursement, nor for an advance that came out even', () => {
        expect(
            expenseCase({
                ...ADVANCE,
                kind: 'reimbursement',
                shortfall: SHORTFALL,
            }),
        ).toBeNull();
        expect(expenseCase(ADVANCE)).toBeNull();
    });
});

describe('what a case says happened', () => {
    it('names the person by their first name', () => {
        expect(firstName('  Diego Herrera Luna ')).toBe('Diego');
        expect(firstName('Ana')).toBe('Ana');
    });

    it('reads what was given and accepted in cents, none as zero', () => {
        expect(caseFigures(ADVANCE)).toEqual({
            given: 1_450_000,
            proven: 1_532_000,
        });
        expect(
            caseFigures({ ...ADVANCE, released: null, proven: null }),
        ).toEqual({ given: 0, proven: 0 });
    });
});

describe('where the money went', () => {
    it('adds what was recognized of each accepted receipt by category, the largest first, its bar against the largest', () => {
        const lines = [
            line({ category: 'Transporte', amount: '300.00' }),
            line({ category: 'Hospedaje', amount: '500.00' }),
            line({
                category: 'Transporte',
                amount: '400.00',
                accepted: '100.00',
            }),
            line({ category: 'Alimentos', status: 'rejected' }),
            line({ category: 'Alimentos', status: 'pending' }),
            line({ category: 'Casetas', phase: 'estimate' }),
        ];

        expect(spentByCategory(lines)).toEqual([
            { category: 'Hospedaje', cents: 50_000, percent: 100 },
            { category: 'Transporte', cents: 40_000, percent: 80 },
        ]);
        // What was recognized adds up to what was proven: never what was claimed of one accepted up to its cap.
        expect(
            spentByCategory(lines).reduce((sum, row) => sum + row.cents, 0),
        ).toBe(90_000);
        expect(spentByCategory([])).toEqual([]);
    });

    it('keeps what the person wrote of an accepted receipt over its cap, and nothing else', () => {
        expect(
            overCapNotes([
                line({
                    category: 'Transporte',
                    exceedsPolicy: true,
                    description: ' Vuelo de regreso cambiado ',
                }),
                line({ exceedsPolicy: true, description: '   ' }),
                line({ exceedsPolicy: true, description: null }),
                line({ description: 'Hotel del congreso' }),
                line({
                    exceedsPolicy: true,
                    status: 'rejected',
                    description: 'Cena',
                }),
            ]),
        ).toEqual(['Transporte: Vuelo de regreso cambiado']);
    });

    it('says why the person went past the policy first, and what it was only without that', () => {
        expect(
            overCapNotes([
                line({
                    category: 'Transporte',
                    exceedsPolicy: true,
                    description: 'Vuelo de regreso',
                    overrunReason: ' Lo cambiaron por la junta ',
                }),
                line({
                    exceedsPolicy: true,
                    description: 'Dos noches',
                    overrunReason: '  ',
                }),
            ]),
        ).toEqual([
            'Transporte: Lo cambiaron por la junta',
            'Hospedaje: Dos noches',
        ]);
    });
});
