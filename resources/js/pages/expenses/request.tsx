import { Head, setLayoutProps } from '@inertiajs/react';
import LineReview from '@/components/expenses/line-review';
import PortalRequestLines from '@/components/expenses/portal-request-lines';
import RequestActions from '@/components/expenses/request-actions';
import RequestApprovals from '@/components/expenses/request-approvals';
import RequestConfirmReturn from '@/components/expenses/request-confirm-return';
import RequestFacts from '@/components/expenses/request-facts';
import RequestPay from '@/components/expenses/request-pay';
import RequestResolveOverdue from '@/components/expenses/request-resolve-overdue';
import RequestSettlement from '@/components/expenses/request-settlement';
import Notice from '@/components/humetria/notice';
import PageHeader from '@/components/humetria/page-header';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { expenseStatusTone } from '@/lib/expenses/status';
import { index as expensesIndex } from '@/routes/tenant/expenses';
import { file } from '@/routes/tenant/expenses/lines';
import { index } from '@/routes/tenant/expenses/requests';
import type {
    ExpenseApprovalStep,
    ExpenseRequestDetail,
    PortalExpenseLine,
} from '@/types';

/**
 * One request of Gastos in the panel: what it says, each step it went through, its lines (above the policy, what the SAT
 * said of each invoice) and, for accounting or the owner: releasing or rejecting an advance that waits, reviewing what was
 * spent receipt by receipt, confirming the return of what was left over of an advance, recording how an overdue advance
 * was resolved, and marking a reimbursement paid.
 */
export default function ExpenseRequestPage({
    request,
    approvals,
    lines,
    canDecide,
    canReview,
    canConfirmReturn,
    canPay,
    canResolveOverdue,
    ownRequest,
}: {
    request: ExpenseRequestDetail;
    approvals: ExpenseApprovalStep[];
    lines: PortalExpenseLine[];
    canDecide: boolean;
    canReview: boolean;
    canConfirmReturn: boolean;
    canPay: boolean;
    /** An advance not proven by its day: accounting records how it was resolved. */
    canResolveOverdue: boolean;
    /** Whether whoever looks asked for it: they never decide it. */
    ownRequest: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const title = `${request.kindLabel} de ${pesosWithCode(request.amount)}`;

    setLayoutProps({
        breadcrumbs: [
            { title: 'Ordena tu operación' },
            { title: 'Gastos', href: expensesIndex.url(tenantSlug) },
            { title: 'Solicitudes', href: index.url(tenantSlug) },
            { title: request.name },
        ],
    });

    return (
        <>
            <Head title={`${title} · ${request.name}`} />
            <div className="flex w-full flex-col gap-6 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <PageHeader
                    caption={request.name}
                    title={title}
                    status={
                        <Badge
                            variant={expenseStatusTone(
                                request.status,
                                request.statusLabel,
                            )}
                        >
                            {request.statusLabel}
                        </Badge>
                    }
                >
                    {canDecide && <RequestActions request={request} />}
                    {canPay && <RequestPay request={request} />}
                    {canConfirmReturn && (
                        <RequestConfirmReturn request={request} />
                    )}
                    {canResolveOverdue && (
                        <RequestResolveOverdue request={request} />
                    )}
                </PageHeader>
                {ownRequest && (
                    <Notice>
                        Tú pediste esta solicitud: la decide otra persona de
                        contabilidad o el dueño de la empresa.
                    </Notice>
                )}
                <RequestSettlement request={request} />
                <RequestFacts request={request} />
                <RequestApprovals approvals={approvals} />
                <PortalRequestLines
                    lines={lines.filter((line) => line.phase === 'estimate')}
                    title="Conceptos estimados"
                    id="expense-estimates"
                />
                <PortalRequestLines
                    lines={lines.filter((line) => line.phase === 'actual')}
                    title={
                        request.kind === 'advance'
                            ? 'Comprobación'
                            : 'Conceptos'
                    }
                    receiptHref={(line, kind) =>
                        file.url({
                            tenant: tenantSlug,
                            expenseRequest: request.id,
                            line: line.id,
                            kind,
                        })
                    }
                    actions={(line) =>
                        canReview && line.status === 'pending' ? (
                            <LineReview requestId={request.id} line={line} />
                        ) : null
                    }
                />
            </div>
        </>
    );
}
