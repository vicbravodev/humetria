import { describe, expect, it } from 'vite-plus/test';

import {
    undoLineText,
    undoRequestText,
    undoUntilText,
} from '@/lib/expenses/undo';

describe('undoing a decision of accounting (C-29)', () => {
    it('says a receipt goes back to review and what that does to its request', () => {
        expect(undoLineText('Hospedaje', 'reimbursement', 'approved')).toEqual({
            title: '¿Deshacer la decisión sobre Hospedaje?',
            description:
                'Hospedaje vuelve a «Por revisar» y la solicitud deja de estar lista para pagar. Solo lo ve contabilidad: la persona no recibe aviso.',
        });
        expect(
            undoLineText('Hospedaje', 'advance', 'approved').description,
        ).toBe(
            'Hospedaje vuelve a «Por revisar» y el anticipo deja de esperar la devolución. Solo lo ve contabilidad: la persona no recibe aviso.',
        );
        expect(
            undoLineText('Hospedaje', 'advance', 'settled').description,
        ).toBe(
            'Hospedaje vuelve a «Por revisar» y el anticipo se vuelve a abrir. Solo lo ve contabilidad: la persona no recibe aviso.',
        );
        expect(
            undoLineText('Alimentos', 'reimbursement', 'in_review').description,
        ).toBe(
            'Alimentos vuelve a «Por revisar». Solo lo ve contabilidad: la persona no recibe aviso.',
        );
    });

    it('says where the request goes back to for each decision on it', () => {
        expect(undoRequestText('payment')).toEqual({
            button: 'Deshacer pago',
            title: '¿Deshacer el pago del reembolso?',
            description:
                'La solicitud vuelve a estar lista para pagar. Solo lo ve contabilidad: la persona no recibe aviso.',
        });
        expect(undoRequestText('return').title).toBe(
            '¿Deshacer la devolución confirmada?',
        );
        expect(undoRequestText('release').description).toBe(
            'El anticipo vuelve a contabilidad, como antes de entregarlo. Solo lo ve contabilidad: la persona no recibe aviso.',
        );
        expect(undoRequestText('rejection').button).toBe('Deshacer rechazo');
    });

    it('says until when it can be undone, or nothing without a limit', () => {
        expect(undoUntilText('2026-11-27')).toBe(
            'Se puede deshacer hasta el 27 nov 2026.',
        );
        expect(undoUntilText(null)).toBeNull();
    });
});
