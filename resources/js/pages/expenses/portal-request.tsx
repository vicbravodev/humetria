import { Head } from '@inertiajs/react';
import PortalFixScreen from '@/components/expenses/portal-fix-screen';
import PortalLeftoverScreen from '@/components/expenses/portal-leftover-screen';
import PortalProveScreen from '@/components/expenses/portal-prove-screen';
import PortalRequestDetail from '@/components/expenses/portal-request-detail';
import PortalSendProof from '@/components/expenses/portal-send-proof';
import PortalWaitingScreen from '@/components/expenses/portal-waiting-screen';
import WorkerFrame from '@/components/worker-frame';
import { portalScreen } from '@/lib/expenses/portal';
import { show } from '@/routes/portal/expenses';
import type {
    ExpenseOption,
    PortalExpenseDetail,
    PortalExpenseLine,
    PortalNoInvoice,
    PortalPolicy,
} from '@/types';

/**
 * One request of the person in their portal, in usted, on the screen of what they do next: prove the advance whose money
 * was given (or say its day went by), fix what accounting rejected, return what was left over, see where it waits; or its
 * detail once nothing waits on them.
 */
export default function ExpensesPortalRequest({
    slug,
    company,
    request,
    lines,
    canSubmitProof,
    missingReceipts,
    canCancel,
    today,
    categories,
    noInvoice,
    caps,
}: {
    slug: string;
    company: string;
    request: PortalExpenseDetail;
    lines: PortalExpenseLine[];
    canAddProof: boolean;
    canSubmitProof: boolean;
    /** How many expenses spent of the advance still wait for their receipt: the proof does not go without them. */
    missingReceipts: number;
    canCancel: boolean;
    today: string;
    categories: ExpenseOption[];
    /** While proving, the most the person's policy takes of a receipt without invoice; null without one. */
    noInvoice: PortalNoInvoice | null;
    caps: PortalPolicy['caps'];
}) {
    const screen = portalScreen(request, lines);
    const proving = screen === 'prove' || screen === 'overdue';

    return (
        <WorkerFrame
            company={company}
            back={show.url(slug)}
            actions={
                proving && (canSubmitProof || missingReceipts > 0) ? (
                    <PortalSendProof
                        slug={slug}
                        requestId={request.id}
                        lines={lines}
                    />
                ) : undefined
            }
        >
            <Head title={`${request.kindLabel} · Mis gastos`} />
            {proving && (
                <PortalProveScreen
                    slug={slug}
                    request={request}
                    lines={lines}
                    today={today}
                    categories={categories}
                    policy={{ caps, noInvoice }}
                />
            )}
            {screen === 'fix' && (
                <PortalFixScreen
                    slug={slug}
                    request={request}
                    lines={lines}
                    canCancel={canCancel}
                />
            )}
            {screen === 'leftover' && (
                <PortalLeftoverScreen
                    slug={slug}
                    request={request}
                    lines={lines}
                />
            )}
            {screen === 'waiting' && (
                <PortalWaitingScreen
                    slug={slug}
                    request={request}
                    lines={lines}
                    canCancel={canCancel}
                />
            )}
            {screen === 'detail' && (
                <PortalRequestDetail
                    slug={slug}
                    request={request}
                    lines={lines}
                    canCancel={canCancel}
                />
            )}
        </WorkerFrame>
    );
}
