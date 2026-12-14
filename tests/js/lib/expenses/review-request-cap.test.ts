import { describe, expect, it } from 'vite-plus/test';

import { reviewChecks } from '@/lib/expenses/review';
import type { ReviewExpenseLine } from '@/types';

const LINE: ReviewExpenseLine = {
    id: 'l1',
    phase: 'actual',
    status: 'pending',
    rejectionReason: null,
    category: 'Alimentos',
    amount: '1045.00',
    accepted: null,
    exceedsPolicy: true,
    spentOn: '2026-11-10',
    description: 'Cena con cliente',
    overrunReason: null,
    receipts: ['photo'],
    deductible: false,
    paidWith: 'own',
    sat: null,
    invoiceTotal: null,
    invoice: null,
    cap: '800.00',
    upToCap: '800.00',
    noInvoiceRequest: null,
    satCheckedAt: null,
    taxes: null,
    undo: null,
};

const TRIP = { startsOn: '2026-11-09', endsOn: '2026-11-11' };

describe('the cap without invoice per request (C-17)', () => {
    it('says what the request adds up without invoice against its cap, on a receipt marked for it', () => {
        expect(
            reviewChecks(
                {
                    ...LINE,
                    amount: '600.00',
                    cap: '800.00',
                    noInvoiceRequest: { cap: '2000.00', total: '2450.00' },
                },
                TRIP,
            )[0],
        ).toEqual({
            tone: 'warning',
            label: 'Excede',
            text: 'Sin factura, la solicitud suma $2,450.00\u00A0MXN; su tope por solicitud es $2,000.00\u00A0MXN. Se pasa por $450.00\u00A0MXN.',
        });
    });

    it('says nothing of it while the request is within its cap, or of a receipt not marked', () => {
        const labels = (line: Partial<ReviewExpenseLine>) =>
            reviewChecks(
                { ...LINE, amount: '600.00', cap: '800.00', ...line },
                TRIP,
            ).map((check) => check.label);

        expect(
            labels({ noInvoiceRequest: { cap: '2000.00', total: '2000.00' } }),
        ).toEqual(['Sin CFDI', 'En fechas']);
        expect(
            labels({
                exceedsPolicy: false,
                noInvoiceRequest: { cap: '2000.00', total: '2450.00' },
            }),
        ).toEqual(['Sin CFDI', 'En fechas']);
    });
});
