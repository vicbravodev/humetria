import { pesosText } from '@/lib/expenses/pesos';
import { shortDate } from '@/lib/leave/format';
import { countOf } from '@/lib/plural';
import type { PortalExpenseAttention } from '@/types';

/** The calendar days from one Y-m-d to another, negative once it went by; noon in UTC, so no change of hour moves it. */
function daysBetween(from: string, to: string): number {
    const day = 24 * 60 * 60 * 1000;

    return Math.round(
        (Date.parse(`${to}T12:00:00Z`) - Date.parse(`${from}T12:00:00Z`)) / day,
    );
}

/** «Faltan 4 días», «Falta 1 día», «Vence hoy», «Venció el 18 nov 2026»: the day to prove an advance, seen from today. */
export function dueLabel(today: string, dueOn: string): string {
    const left = daysBetween(today, dueOn);

    if (left < 0) {
        return `Venció el ${shortDate(dueOn)}`;
    }

    if (left === 0) {
        return 'Vence hoy';
    }

    return left === 1 ? 'Falta 1 día' : `Faltan ${left} días`;
}

/** What waits on the person, said as what they do next. */
export function attentionTitle(item: PortalExpenseAttention): string {
    switch (item.kind) {
        case 'prove':
            return 'Comprobar anticipo';
        case 'overdue':
            return 'Su plazo venció';
        case 'fix':
            return `Corrija ${countOf(item.rejected, 'comprobante', 'comprobantes')}`;
        case 'return':
            return `Devuelva ${pesosText(item.owed ?? '0')}`;
    }
}
