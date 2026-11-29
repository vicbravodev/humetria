import { pesosText } from '@/lib/expenses/pesos';
import type { PortalNoInvoice } from '@/types';

const PAST = 'Si pasa de ahí, se marca como fuera de su política.';

/**
 * What the person's policy takes without invoice, in usted (C-17, lienzo PortalSinFactura): the cap of each expense, the
 * cap of the request with what is left of it, or both; null without either.
 */
export function noInvoiceText(caps: PortalNoInvoice): string | null {
    const { perExpense, perRequest, left } = caps;

    if (perRequest === null) {
        return perExpense === null
            ? null
            : `Su empresa acepta hasta ${pesosText(perExpense)} por gasto sin factura; si pasa de ahí, se marca como fuera de su política.`;
    }

    const cap =
        perExpense === null
            ? `${pesosText(perRequest)} sin factura por solicitud`
            : `${pesosText(perExpense)} por gasto sin factura y ${pesosText(perRequest)} por solicitud`;

    return `Su empresa acepta hasta ${cap}; le quedan ${pesosText(left ?? '0.00')}. ${PAST}`;
}
