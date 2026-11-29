import { describe, expect, it } from 'vite-plus/test';

import {
    EXPENSE_QUEUE_TABS,
    emptyQueueText,
    expenseQueueQuery,
} from '@/lib/expenses/queue';

describe("the panel's requests of Gastos", () => {
    it('lists its tabs in order, the open ones first to find them at once', () => {
        expect(EXPENSE_QUEUE_TABS.map(({ label }) => label)).toEqual([
            'Abiertas',
            'Por liberar',
            'Por revisar',
            'Por pagar o devolver',
            'Vencidos',
            'Todas',
        ]);
    });

    it('keeps in the address only what differs from the first tab without a search', () => {
        expect(
            expenseQueueQuery({ tab: 'release', q: '', center: '' }),
        ).toEqual({});
        expect(
            expenseQueueQuery({ tab: 'overdue', q: 'ana', center: '' }),
        ).toEqual({ tab: 'overdue', q: 'ana' });
        expect(expenseQueueQuery({ tab: 'open', q: '', center: '' })).toEqual({
            tab: 'open',
        });
    });

    it('keeps the work center across tabs and searches', () => {
        expect(
            expenseQueueQuery({ tab: 'all', q: 'ana', center: 'c-1' }),
        ).toEqual({ tab: 'all', q: 'ana', center: 'c-1' });
        expect(
            expenseQueueQuery({ tab: 'release', q: '', center: 'c-1' }),
        ).toEqual({ center: 'c-1' });
    });

    it('says why a tab is empty', () => {
        expect(emptyQueueText('release', '')).toBe(
            'No hay anticipos por liberar.',
        );
        expect(emptyQueueText('all', '')).toBe('Aún no hay solicitudes.');
        expect(emptyQueueText('open', '')).toBe(
            'No hay solicitudes abiertas: todas están cerradas.',
        );
        expect(emptyQueueText('review', 'ana')).toBe(
            'No hay solicitudes de «ana» aquí.',
        );
    });
});
