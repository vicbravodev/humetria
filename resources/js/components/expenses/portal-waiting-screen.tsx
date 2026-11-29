import CaseTimeline from '@/components/expenses/case-timeline';
import PortalCancel from '@/components/expenses/portal-cancel';
import PortalRequestError from '@/components/expenses/portal-request-error';
import PortalScreenHead from '@/components/expenses/portal-screen-head';
import PortalSpentList from '@/components/expenses/portal-spent-list';
import { pesosText } from '@/lib/expenses/pesos';
import { waitingSteps } from '@/lib/expenses/portal';
import { shortSpan } from '@/lib/leave/format';
import type { PortalExpenseDetail, PortalExpenseLine } from '@/types';

/**
 * A request that waits on its manager or on accounting (lienzo PortalEspera): where it goes, step by step, what was asked
 * for, and cancelling it, quietly, at the foot.
 */
export default function PortalWaitingScreen({
    slug,
    request,
    lines,
    canCancel,
}: {
    slug: string;
    request: PortalExpenseDetail;
    lines: PortalExpenseLine[];
    canCancel: boolean;
}) {
    const advance = request.kind === 'advance';

    return (
        <>
            <PortalScreenHead
                title={`${request.kindLabel} de ${pesosText(request.amount)}`}
                subtitle={`${request.reason} · ${shortSpan(request.startsOn, request.endsOn)}`}
            />
            <PortalRequestError />
            <section aria-label="En qué va" className="card">
                <CaseTimeline steps={waitingSteps(request)} />
            </section>
            <PortalSpentList
                id="expense-lines"
                title={advance ? 'Lo que estimó' : 'Sus gastos'}
                slug={slug}
                requestId={request.id}
                lines={lines.filter(
                    (line) => line.phase === (advance ? 'estimate' : 'actual'),
                )}
                pendingLabel={null}
            />
            {canCancel && (
                <PortalCancel
                    slug={slug}
                    requestId={request.id}
                    given={false}
                />
            )}
        </>
    );
}
