import { mxnWithCode } from '@/lib/mxn';
import type { WhatsAppMonth } from '@/types';

/** What the card of the demo requests says: how many wait for someone. */
export function demosLine(waiting: number): string {
    return waiting === 0
        ? 'Ninguna espera respuesta.'
        : `${waiting} ${waiting === 1 ? 'espera' : 'esperan'} respuesta.`;
}

/** What the card of the quiet companies says. */
export function quietLine(quiet: number): string {
    return quiet === 0
        ? 'Todas tuvieron un acceso en el último mes.'
        : `${quiet} ${quiet === 1 ? 'empresa no tiene' : 'empresas no tienen'} un acceso en 30 días: vale la pena escribirles.`;
}

/** What the card of WhatsApp says: Meta's cost, what the companies were charged and what stays. */
export function whatsAppLine(whatsApp: WhatsAppMonth): string {
    return whatsApp.messages === 0
        ? 'Todavía no sale ningún mensaje este mes.'
        : `Costo de Meta ${mxnWithCode(whatsApp.costCents)} · cobrado ${mxnWithCode(whatsApp.chargedCents)} · margen ${mxnWithCode(whatsApp.marginCents)}.`;
}
