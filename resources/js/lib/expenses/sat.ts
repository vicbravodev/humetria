import type { ExpenseSatStatus } from '@/types';

const LABELS: Record<ExpenseSatStatus, string> = {
    pending: 'Consultando al SAT',
    valid: 'Vigente en el SAT',
    cancelled: 'Cancelada en el SAT',
    not_found: 'No está en el SAT',
    unavailable: 'El SAT no respondió',
};

/** What the SAT said of an invoice, in a few words: informative, it never stops anything. */
export function satLabel(status: ExpenseSatStatus): string {
    return LABELS[status];
}

/** Whether what the SAT said should stop whoever decides to look twice: a cancelled invoice or one it does not know. */
export function satWarns(status: ExpenseSatStatus): boolean {
    return status === 'cancelled' || status === 'not_found';
}
