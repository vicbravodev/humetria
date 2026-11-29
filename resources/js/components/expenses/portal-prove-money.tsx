import PortalMoneyCard from '@/components/expenses/portal-money-card';
import { proofFigures } from '@/lib/expenses/portal';
import type { PortalExpenseLine } from '@/types';

/**
 * The money of an advance being proven: what was proven so far, accepted and still to review, and what is left; past its
 * day, what is still to prove, big (lienzo PortalVencido).
 */
export default function PortalProveMoney({
    released,
    lines,
    overdue,
    pendingLabel,
}: {
    released: string | null;
    lines: PortalExpenseLine[];
    overdue: boolean;
    pendingLabel: string;
}) {
    const figures = proofFigures(released, lines);
    const parts = [
        {
            key: 'accepted',
            label: 'Aceptado',
            cents: figures.accepted,
            tone: 'bg-chart-1',
        },
        {
            key: 'pending',
            label: pendingLabel,
            cents: figures.pending,
            tone: 'bg-chart-2',
        },
    ].filter((part) => part.cents > 0);
    const left = {
        label: overdue ? 'Falta comprobar' : 'Le quedan por comprobar',
        cents: figures.left,
        strong: true,
    };

    return (
        <PortalMoneyCard
            label={overdue ? 'Falta comprobar' : 'Comprobado'}
            cents={overdue ? figures.left : figures.accepted + figures.pending}
            scale={figures.given}
            parts={parts}
            lines={{
                before: overdue
                    ? [{ label: 'Entregado', cents: figures.given }]
                    : [],
                after: [left],
            }}
        />
    );
}
