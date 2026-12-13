import { cents } from '@/lib/expenses/case';
import { pesosText } from '@/lib/expenses/pesos';
import type { PortalPendingExpense } from '@/types';

/**
 * What the person keeps to ask for later, in cents: all of it, with its invoice (the XML), without one (a photo or a PDF),
 * still waiting for its receipt («Falta comprobante»), and what can be asked for now (all that has its receipt).
 */
export function pendingFigures(pending: PortalPendingExpense[]): {
    total: number;
    invoiced: number;
    ticket: number;
    missing: number;
    askable: number;
} {
    const sum = (expenses: PortalPendingExpense[]) =>
        expenses.reduce((total, expense) => total + cents(expense.amount), 0);
    const invoiced = sum(
        pending.filter((expense) => expense.receipt === 'xml'),
    );
    const missing = sum(pending.filter((expense) => expense.receipt === null));
    const total = sum(pending);

    return {
        total,
        invoiced,
        ticket: total - invoiced - missing,
        missing,
        askable: total - missing,
    };
}

/** The ids of what goes in a reimbursement unless the person takes it out: what has its receipt, as many as one takes. */
export function sendable(
    pending: PortalPendingExpense[],
    most: number,
): string[] {
    return pending
        .filter((expense) => expense.receipt !== null)
        .slice(0, most)
        .map((expense) => expense.id);
}

/** How much what is marked to send adds up to, in cents. */
export function markedCents(
    pending: PortalPendingExpense[],
    ids: string[],
): number {
    return pending
        .filter((expense) => ids.includes(expense.id))
        .reduce((total, expense) => total + cents(expense.amount), 0);
}

/** Why a proof cannot be sent yet: «Falta el comprobante de Casetas.», or how many; null when nothing waits for one. */
export function missingReceiptText(categories: string[]): string | null {
    if (categories.length === 0) {
        return null;
    }

    return categories.length === 1
        ? `Falta el comprobante de ${categories[0]}.`
        : `Falta el comprobante de ${categories.length} gastos.`;
}

/** What an expense past the policy goes past: the cap of its category, or the policy (a cap without invoice). */
export function overrunText(
    expense: PortalPendingExpense,
    caps: Partial<Record<string, string>>,
): string {
    const cap = caps[expense.categoryId];

    return cap === undefined
        ? 'Este gasto pasa lo que permite su política.'
        : `Este gasto pasa su tope de ${pesosText(cap)}.`;
}

/** Whether to ask why it goes past the policy: it does and nobody said why yet, or the server says it is missing. */
export function asksWhy(
    expense: PortalPendingExpense,
    error: string | undefined,
): boolean {
    return (
        error !== undefined ||
        (expense.exceedsPolicy && expense.overrunReason === null)
    );
}
