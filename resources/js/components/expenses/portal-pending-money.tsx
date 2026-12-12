import PortalMoneyCard from '@/components/expenses/portal-money-card';
import { pendingFigures } from '@/lib/expenses/pending';
import type { PortalPendingExpense } from '@/types';

/**
 * What the person keeps to ask for later, on the money card of an advance (lienzo GV2Portal): all of it big, and its parts,
 * with their invoice, without one and still waiting for their receipt.
 */
export default function PortalPendingMoney({
    pending,
}: {
    pending: PortalPendingExpense[];
}) {
    const figures = pendingFigures(pending);
    const parts = [
        {
            key: 'invoiced',
            label: 'Con factura',
            cents: figures.invoiced,
            tone: 'bg-chart-1',
        },
        {
            key: 'ticket',
            label: 'Sin factura',
            cents: figures.ticket,
            tone: 'bg-chart-2',
        },
        {
            key: 'missing',
            label: 'Falta comprobante',
            cents: figures.missing,
            tone: 'bg-chart-3',
        },
    ].filter((part) => part.cents > 0);

    return (
        <PortalMoneyCard
            label="Por enviar"
            cents={figures.total}
            scale={figures.total}
            parts={parts}
            lines={{ before: [], after: [] }}
        />
    );
}
