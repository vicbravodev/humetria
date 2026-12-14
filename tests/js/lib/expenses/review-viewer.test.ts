import { describe, expect, it } from 'vite-plus/test';

import { shownFile, viewerTitle } from '@/lib/expenses/review';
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

describe('the viewer of a receipt', () => {
    it('shows the file chosen when the receipt has it, else its PDF or photo, else its XML', () => {
        expect(shownFile(['xml', 'pdf'], null)).toBe('pdf');
        expect(shownFile(['xml', 'pdf'], 'xml')).toBe('xml');
        expect(shownFile(['photo'], 'xml')).toBe('photo');
        expect(shownFile(['xml'], null)).toBe('xml');
        expect(shownFile([], null)).toBeNull();
    });

    it('names an invoice by who issued it, and any other receipt by its category', () => {
        expect(
            viewerTitle({
                ...LINE,
                invoice: {
                    issuer: 'Fiesta Inn',
                    rfc: 'FIM980312AB4',
                    uuid: 'U',
                    total: '1.00',
                },
            }),
        ).toBe('Factura de Fiesta Inn');
        expect(
            viewerTitle({
                ...LINE,
                invoice: {
                    issuer: null,
                    rfc: 'FIM980312AB4',
                    uuid: 'U',
                    total: '1.00',
                },
            }),
        ).toBe('Factura de Alimentos');
        expect(viewerTitle(LINE)).toBe('Comprobante de Alimentos');
    });
});
