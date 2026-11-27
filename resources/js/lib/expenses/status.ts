import type { ExpenseRequestStatus } from '@/types';

type Tone = 'default' | 'success' | 'destructive' | 'secondary';

const TONES: Record<ExpenseRequestStatus, Tone> = {
    awaiting_manager: 'default',
    awaiting_accounting: 'default',
    in_review: 'default',
    released: 'success',
    approved: 'success',
    settled: 'secondary',
    rejected: 'destructive',
    cancelled: 'secondary',
};

/** What the server calls an advance overdue and unresolved, released or in review alike. */
const OVERDUE = 'Vencido';

/**
 * The tone of the badge of a request: what waits for someone is in the accent; an advance overdue, as its label says it, is
 * a problem whatever its status.
 */
export function expenseStatusTone(
    status: ExpenseRequestStatus,
    label?: string,
): Tone {
    return label === OVERDUE ? 'destructive' : TONES[status];
}

/** Who has a request now, in usted: its manager by name, or accounting once it left the managers (to release or to review). */
export function withWhom(
    status: ExpenseRequestStatus,
    approver: string | null,
): string | null {
    if (status === 'awaiting_manager' && approver !== null) {
        return `La tiene ${approver}.`;
    }

    return status === 'awaiting_accounting' || status === 'in_review'
        ? 'La tiene contabilidad.'
        : null;
}
