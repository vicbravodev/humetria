import { shortDate } from '@/lib/leave/format';
import type { ExpenseRequestDetail, ExpenseRequestUndo } from '@/types';

/** Undoing is internal to accounting (C-29): every dialog says so. */
const INTERNAL = 'Solo lo ve contabilidad: la persona no recibe aviso.';

/** What else changes when a receipt goes back to review, by the request it is part of. */
function lineConsequence(
    kind: ExpenseRequestDetail['kind'],
    status: ExpenseRequestDetail['status'],
): string {
    if (status === 'settled') {
        return ' y el anticipo se vuelve a abrir';
    }

    if (status === 'approved') {
        return kind === 'advance'
            ? ' y el anticipo deja de esperar la devolución'
            : ' y la solicitud deja de estar lista para pagar';
    }

    return '';
}

/** The dialog to undo the review of a receipt (lienzo AjDeshacer): it goes back to «Por revisar». */
export function undoLineText(
    category: string,
    kind: ExpenseRequestDetail['kind'],
    status: ExpenseRequestDetail['status'],
): { title: string; description: string } {
    return {
        title: `¿Deshacer la decisión sobre ${category}?`,
        description: `${category} vuelve a «Por revisar»${lineConsequence(kind, status)}. ${INTERNAL}`,
    };
}

const REQUEST: Record<
    ExpenseRequestUndo['kind'],
    { button: string; title: string; back: string }
> = {
    payment: {
        button: 'Deshacer pago',
        title: '¿Deshacer el pago del reembolso?',
        back: 'La solicitud vuelve a estar lista para pagar.',
    },
    return: {
        button: 'Deshacer devolución',
        title: '¿Deshacer la devolución confirmada?',
        back: 'El anticipo vuelve a esperar la devolución de lo que sobró.',
    },
    release: {
        button: 'Deshacer entrega',
        title: '¿Deshacer la entrega del anticipo?',
        back: 'El anticipo vuelve a contabilidad, como antes de entregarlo.',
    },
    rejection: {
        button: 'Deshacer rechazo',
        title: '¿Deshacer el rechazo del anticipo?',
        back: 'El anticipo vuelve a contabilidad para entregarlo o rechazarlo.',
    },
};

/** The button and the dialog to undo the decision of accounting on the request as a whole. */
export function undoRequestText(kind: ExpenseRequestUndo['kind']): {
    button: string;
    title: string;
    description: string;
} {
    const { button, title, back } = REQUEST[kind];

    return { button, title, description: `${back} ${INTERNAL}` };
}

/** Until which day it can still be undone (Y-m-d in Mexico City), or nothing when the company set no limit. */
export function undoUntilText(until: string | null): string | null {
    return until === null
        ? null
        : `Se puede deshacer hasta el ${shortDate(until)}.`;
}
