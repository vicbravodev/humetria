import { describe, expect, it } from 'vite-plus/test';

import {
    balanceSegments,
    daysLeftText,
    neighbors,
    previewOf,
    receiptsText,
    reviewChecks,
    shownFile,
    viewerTitle,
} from '@/lib/expenses/review';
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
    sat: null,
    invoiceTotal: null,
    invoice: null,
    cap: '800.00',
    upToCap: '800.00',
    noInvoiceRequest: null,
    satCheckedAt: null,
    taxes: null,
};

const TRIP = { startsOn: '2026-11-09', endsOn: '2026-11-11' };

describe('the review of a receipt', () => {
    it('says how many days are left to prove an advance, or since it is due', () => {
        expect(daysLeftText('2026-11-14', '2026-11-18')).toBe('Faltan 4 días');
        expect(daysLeftText('2026-11-17', '2026-11-18')).toBe('Falta 1 día');
        expect(daysLeftText('2026-11-18', '2026-11-18')).toBe('Vence hoy');
        expect(daysLeftText('2026-11-19', '2026-11-18')).toBe(
            'Venció hace 1 día',
        );
        expect(daysLeftText('2026-12-01', '2026-11-18')).toBe(
            'Venció hace 13 días',
        );
        expect(daysLeftText('2026-11-14', 'no es fecha')).toBe('');
    });
});

describe('the plain-language checks of a receipt', () => {
    it('says in plain words what a receipt is over, what it lacks and whether it is of the trip', () => {
        expect(reviewChecks(LINE, TRIP)).toEqual([
            {
                tone: 'warning',
                label: 'Excede',
                text: 'Tope de Alimentos sin factura: $800.00\u00A0MXN. Se pasa por $245.00\u00A0MXN.',
            },
            {
                tone: 'outline',
                label: 'Sin CFDI',
                text: 'No es deducible: no trae factura.',
            },
            {
                tone: 'success',
                label: 'En fechas',
                text: 'El gasto es del 10 nov 2026, dentro de las fechas de la solicitud.',
            },
        ]);
    });

    it('says what the SAT answered of an invoice, what part of it is claimed, and what was recognized of it', () => {
        expect(
            reviewChecks(
                {
                    ...LINE,
                    status: 'accepted',
                    accepted: '800.00',
                    deductible: true,
                    cap: '1500.00',
                    exceedsPolicy: false,
                    sat: 'cancelled',
                    invoiceTotal: '8968.28',
                    spentOn: '2026-11-13',
                },
                TRIP,
            ),
        ).toEqual([
            {
                tone: 'success',
                label: 'Aceptado hasta el tope',
                text: 'Se reconocieron $800.00\u00A0MXN de $1,045.00\u00A0MXN; la diferencia la cubre la persona.',
            },
            {
                tone: 'destructive',
                label: 'Cancelada en el SAT',
                text: 'La factura está cancelada: revísala antes de aceptarla.',
            },
            {
                tone: 'secondary',
                label: 'Parte de la factura',
                text: 'La factura es por $8,968.28\u00A0MXN; se reclaman $1,045.00\u00A0MXN.',
            },
            {
                tone: 'warning',
                label: 'Fuera de fechas',
                text: 'El gasto es del 13 nov 2026, fuera de las fechas de la solicitud (9 al 11 nov 2026).',
            },
        ]);
    });
});

describe('the checks a receipt passes', () => {
    it('says nothing is over when the receipt is at its cap, and the SAT check while it waits, or when it is valid', () => {
        const checks = (line: Partial<ReviewExpenseLine>) =>
            reviewChecks({ ...LINE, ...line }, TRIP).map(
                (check) => check.label,
            );

        expect(checks({ amount: '800.00', deductible: true })).toEqual([
            'En fechas',
        ]);
        expect(checks({ deductible: true, cap: null, sat: 'pending' })).toEqual(
            ['Consultando al SAT', 'En fechas'],
        );
        expect(checks({ deductible: true, cap: null, sat: 'valid' })).toEqual([
            'Vigente en el SAT',
            'En fechas',
        ]);
        expect(
            checks({ deductible: true, cap: null, sat: 'not_found' }),
        ).toEqual(['No está en el SAT', 'En fechas']);
        expect(
            checks({ deductible: true, cap: null, sat: 'unavailable' }),
        ).toEqual(['El SAT no respondió', 'En fechas']);
        expect(checks({ deductible: true, cap: '1500.00' })).toEqual([
            'En fechas',
        ]);
        expect(checks({ deductible: true, cap: null, spentOn: null })).toEqual(
            [],
        );
    });

    it('says the cap with invoice when the receipt has one', () => {
        expect(
            reviewChecks(
                {
                    ...LINE,
                    deductible: true,
                    amount: '1600.00',
                    cap: '1500.00',
                },
                TRIP,
            )[0],
        ).toEqual({
            tone: 'warning',
            label: 'Excede',
            text: 'Tope de Alimentos: $1,500.00\u00A0MXN. Se pasa por $100.00\u00A0MXN.',
        });
    });
});

describe('the balance of a request in review', () => {
    it('splits the balance in accepted, to review and what would be left, by what each weighs', () => {
        expect(
            balanceSegments({
                base: '12000.00',
                accepted: '7968.28',
                pending: '3964.92',
                rest: '66.80',
                short: false,
                reviewed: 1,
                count: 3,
            }),
        ).toEqual([
            {
                key: 'accepted',
                label: 'Aceptado',
                percent: '66.4',
                tone: 'bg-chart-1',
            },
            {
                key: 'pending',
                label: 'Por revisar',
                percent: '33.0',
                tone: 'bg-chart-2',
            },
            {
                key: 'rest',
                label: 'Sobraría',
                percent: '0.6',
                tone: 'bg-chart-4',
            },
        ]);
        // What is missing is over what was given: the bar is what was spent, and nothing would be left.
        expect(
            balanceSegments({
                base: '1000.00',
                accepted: '1000.00',
                pending: '500.00',
                rest: '500.00',
                short: true,
                reviewed: 1,
                count: 2,
            }).map((segment) => [segment.key, segment.percent]),
        ).toEqual([
            ['accepted', '66.7'],
            ['pending', '33.3'],
        ]);
        expect(
            balanceSegments({
                base: '0.00',
                accepted: '0.00',
                pending: '0.00',
                rest: '0.00',
                short: false,
                reviewed: 0,
                count: 0,
            }),
        ).toEqual([]);
    });
});

describe('the files of a receipt and its neighbors', () => {
    it('names the files of a receipt and which one to show', () => {
        expect(receiptsText(['xml', 'pdf'])).toBe('XML y PDF');
        expect(receiptsText(['photo'])).toBe('Foto');
        expect(receiptsText(['xml'])).toBe('XML');
        expect(receiptsText([])).toBe('Sin comprobante');
        expect(previewOf(['xml', 'pdf', 'photo'])).toBe('pdf');
        expect(previewOf(['xml', 'photo'])).toBe('photo');
        expect(previewOf(['xml'])).toBeNull();
    });

    it('finds the receipt before and after the one open', () => {
        const lines = [{ id: 'a' }, { id: 'b' }, { id: 'c' }];

        expect(neighbors(lines, 'b')).toEqual({
            index: 1,
            previous: 'a',
            next: 'c',
        });
        expect(neighbors(lines, 'a')).toEqual({
            index: 0,
            previous: null,
            next: 'b',
        });
        expect(neighbors(lines, 'c')).toEqual({
            index: 2,
            previous: 'b',
            next: null,
        });
        expect(neighbors(lines, 'x')).toEqual({
            index: -1,
            previous: null,
            next: null,
        });
    });
});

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
