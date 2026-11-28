import { Head } from '@inertiajs/react';
import PortalCancel from '@/components/expenses/portal-cancel';
import PortalLineFix from '@/components/expenses/portal-line-fix';
import PortalOverdueNotice from '@/components/expenses/portal-overdue-notice';
import PortalProofActions from '@/components/expenses/portal-proof-actions';
import PortalRequestError from '@/components/expenses/portal-request-error';
import PortalRequestLines from '@/components/expenses/portal-request-lines';
import PortalRequestSummary from '@/components/expenses/portal-request-summary';
import WorkerFrame from '@/components/worker-access/worker-frame';
import { show } from '@/routes/portal/expenses';
import { file } from '@/routes/portal/expenses/lines';
import type {
    ExpenseOption,
    PortalExpenseDetail,
    PortalExpenseLine,
} from '@/types';

/**
 * One request of the person in their portal, in usted: what they asked for, where it stands and who has it, and its lines;
 * proving the advance whose money was given, fixing what accounting rejected, and cancelling it while they may.
 */
export default function ExpensesPortalRequest({
    slug,
    company,
    request,
    lines,
    canAddProof,
    canSubmitProof,
    canCancel,
    today,
    categories,
}: {
    slug: string;
    company: string;
    request: PortalExpenseDetail;
    lines: PortalExpenseLine[];
    canAddProof: boolean;
    canSubmitProof: boolean;
    canCancel: boolean;
    today: string;
    categories: ExpenseOption[];
}) {
    const advance = request.kind === 'advance';
    const fixable = (line: PortalExpenseLine) =>
        canAddProof ||
        (request.status === 'in_review' && line.status === 'rejected');

    return (
        <WorkerFrame company={company} back={show.url(slug)}>
            <Head title={`${request.kindLabel} · Mis gastos`} />
            <PortalRequestSummary request={request} />
            {request.overdue && !canAddProof && request.proofDueOn !== null && (
                <PortalOverdueNotice dueOn={request.proofDueOn} />
            )}
            <PortalRequestError />
            <PortalRequestLines
                lines={lines.filter((line) => line.phase === 'estimate')}
                title="Conceptos estimados"
            />
            <PortalRequestLines
                lines={lines.filter((line) => line.phase === 'actual')}
                title={advance ? 'Comprobación' : 'Conceptos'}
                id={advance ? 'expense-proof' : 'expense-lines'}
                receiptHref={(line, kind) =>
                    file.url(
                        { tenant: slug, request: request.id, line: line.id },
                        { query: { kind } },
                    )
                }
                actions={(line) =>
                    fixable(line) ? (
                        <PortalLineFix
                            slug={slug}
                            requestId={request.id}
                            line={line}
                            replaceable={line.status === 'rejected'}
                        />
                    ) : null
                }
            />
            {canAddProof && (
                <PortalProofActions
                    slug={slug}
                    requestId={request.id}
                    today={today}
                    categories={categories}
                    canSubmit={canSubmitProof}
                    overdueSince={request.overdue ? request.proofDueOn : null}
                />
            )}
            {canCancel && (
                <PortalCancel
                    slug={slug}
                    requestId={request.id}
                    given={advance && request.status === 'in_review'}
                />
            )}
        </WorkerFrame>
    );
}
