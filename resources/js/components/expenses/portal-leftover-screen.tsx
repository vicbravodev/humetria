import { Banknote } from 'lucide-react';
import PortalMoneyCard from '@/components/expenses/portal-money-card';
import PortalScreenHead from '@/components/expenses/portal-screen-head';
import PortalSpentList from '@/components/expenses/portal-spent-list';
import PortalWhatNow from '@/components/expenses/portal-what-now';
import { cents } from '@/lib/expenses/case';
import { pesosText } from '@/lib/expenses/pesos';
import { proofFigures } from '@/lib/expenses/portal';
import { shortSpan } from '@/lib/leave/format';
import type { PortalExpenseDetail, PortalExpenseLine } from '@/types';

/**
 * An advance with money left over (lienzo PortalPorDevolver): how much, big; what was given against what was accepted and
 * what is to return; and that accounting confirms it once it has it.
 */
export default function PortalLeftoverScreen({
    slug,
    request,
    lines,
}: {
    slug: string;
    request: PortalExpenseDetail;
    lines: PortalExpenseLine[];
}) {
    const owed = cents(request.returned);
    const figures = proofFigures(request.released, lines);

    return (
        <>
            <PortalScreenHead
                title={`Le sobraron ${pesosText(request.returned ?? '0')}`}
                subtitle={`${request.reason} · ${shortSpan(request.startsOn, request.endsOn)}`}
            />
            <PortalMoneyCard
                label="Por devolver"
                cents={owed}
                scale={figures.given}
                parts={[
                    {
                        key: 'accepted',
                        label: 'Aceptado',
                        cents: figures.accepted,
                        tone: 'bg-chart-1',
                    },
                    {
                        key: 'owed',
                        label: 'Por devolver',
                        cents: owed,
                        tone: 'bg-chart-4',
                    },
                ].filter((part) => part.cents > 0)}
                lines={{
                    before: [{ label: 'Entregado', cents: figures.given }],
                    after: [],
                }}
            />
            <PortalWhatNow
                icon={
                    <Banknote
                        aria-hidden
                        className="size-6 shrink-0 text-primary"
                        strokeWidth={1.75}
                    />
                }
            >
                Entrégueselos a contabilidad. En cuanto los reciba lo confirmará
                y su anticipo quedará liquidado.
            </PortalWhatNow>
            <PortalSpentList
                id="expense-proof"
                title="Sus gastos"
                slug={slug}
                requestId={request.id}
                lines={lines.filter((line) => line.phase === 'actual')}
                pendingLabel={null}
            />
        </>
    );
}
