import type { ExpenseQueueTab } from '@/types';

/**
 * The tabs of the panel's requests, in order, with what each holds: first what is not closed yet (C-22), to find at once;
 * the page still opens on «Por liberar», what accounting acts on.
 */
export const EXPENSE_QUEUE_TABS: { tab: ExpenseQueueTab; label: string }[] = [
    { tab: 'open', label: 'Abiertas' },
    { tab: 'release', label: 'Por liberar' },
    { tab: 'review', label: 'Por revisar' },
    { tab: 'pay', label: 'Por pagar o devolver' },
    { tab: 'overdue', label: 'Vencidos' },
    { tab: 'all', label: 'Todas' },
];

/** The query of the list: only what differs from its defaults (the tab it opens on, no search, every work center). */
export function expenseQueueQuery(filters: {
    tab: ExpenseQueueTab;
    q: string;
    center: string;
}): { tab?: string; q?: string; center?: string } {
    return {
        ...(filters.tab === 'release' ? {} : { tab: filters.tab }),
        ...(filters.q === '' ? {} : { q: filters.q }),
        ...(filters.center === '' ? {} : { center: filters.center }),
    };
}

/** What an empty tab says: nothing waits, or the search found nobody. */
export function emptyQueueText(tab: ExpenseQueueTab, q: string): string {
    if (q !== '') {
        return `No hay solicitudes de «${q}» aquí.`;
    }

    return {
        release: 'No hay anticipos por liberar.',
        review: 'No hay comprobaciones por revisar.',
        pay: 'No hay reembolsos por pagar.',
        overdue: 'No hay anticipos vencidos.',
        open: 'No hay solicitudes abiertas: todas están cerradas.',
        all: 'Aún no hay solicitudes.',
    }[tab];
}
