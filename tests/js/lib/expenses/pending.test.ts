import { describe, expect, it } from 'vite-plus/test';

import {
    asksWhy,
    markedCents,
    missingReceiptText,
    overrunText,
    pendingFigures,
    sendable,
} from '@/lib/expenses/pending';
import type { PortalPendingExpense } from '@/types';

function kept(overrides: Partial<PortalPendingExpense>): PortalPendingExpense {
    return {
        id: 'd',
        category: 'Hospedaje',
        categoryId: 'hotel',
        amount: '100.00',
        spentOn: '2026-12-09',
        description: null,
        exceedsPolicy: false,
        overrunReason: null,
        receipt: 'photo',
        invoice: null,
        ...overrides,
    };
}

const PENDING = [
    kept({ id: 'hotel', amount: '1850.00', receipt: 'xml' }),
    kept({ id: 'meals', amount: '1250.00', receipt: 'photo' }),
    kept({ id: 'pdf', amount: '100.50', receipt: 'pdf' }),
    kept({ id: 'toll', amount: '250.00', receipt: null }),
];

describe('what the person keeps to ask for later', () => {
    it('adds up all of it, with invoice, without one and still waiting for its receipt, and what can be asked for now', () => {
        expect(pendingFigures(PENDING)).toEqual({
            total: 3_450_50,
            invoiced: 1_850_00,
            ticket: 1_350_50,
            missing: 250_00,
            askable: 3_200_50,
        });
    });

    it('adds up nothing when there is nothing, and what cannot be read as nothing', () => {
        expect(pendingFigures([])).toEqual({
            total: 0,
            invoiced: 0,
            ticket: 0,
            missing: 0,
            askable: 0,
        });
        expect(pendingFigures([kept({ amount: 'mucho' })]).total).toBe(0);
    });

    it('marks to send only what has its receipt, as many as a request takes', () => {
        expect(sendable(PENDING, 20)).toEqual(['hotel', 'meals', 'pdf']);
        expect(sendable(PENDING, 2)).toEqual(['hotel', 'meals']);
    });

    it('adds up what is marked to send, and nothing when nothing is', () => {
        expect(markedCents(PENDING, ['hotel', 'pdf'])).toBe(1_950_50);
        expect(markedCents(PENDING, [])).toBe(0);
    });
});

describe('why the proof cannot go yet', () => {
    it('names the one expense without its receipt, or counts them', () => {
        expect(missingReceiptText([])).toBeNull();
        expect(missingReceiptText(['Casetas'])).toBe(
            'Falta el comprobante de Casetas.',
        );
        expect(missingReceiptText(['Casetas', 'Taxis'])).toBe(
            'Falta el comprobante de 2 gastos.',
        );
    });
});

describe('an expense past the policy', () => {
    it('says the cap of its category it goes past, or that it goes past the policy', () => {
        expect(overrunText(kept({}), { hotel: '1500.00' })).toBe(
            'Este gasto pasa su tope de $1,500.00.',
        );
        expect(overrunText(kept({}), {})).toBe(
            'Este gasto pasa lo que permite su política.',
        );
    });

    it('asks why when it goes past without a why yet, or when the server says so', () => {
        expect(asksWhy(kept({ exceedsPolicy: true }), undefined)).toBe(true);
        expect(
            asksWhy(
                kept({ exceedsPolicy: true, overrunReason: 'Único hotel' }),
                undefined,
            ),
        ).toBe(false);
        expect(asksWhy(kept({}), undefined)).toBe(false);
        expect(asksWhy(kept({}), 'Cuéntenos por qué se pasó.')).toBe(true);
    });
});
