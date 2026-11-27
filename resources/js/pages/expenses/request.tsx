import { Head, setLayoutProps } from '@inertiajs/react';
import PortalRequestLines from '@/components/expenses/portal-request-lines';
import RequestActions from '@/components/expenses/request-actions';
import RequestApprovals from '@/components/expenses/request-approvals';
import RequestFacts from '@/components/expenses/request-facts';
import Notice from '@/components/humetria/notice';
import PageHeader from '@/components/humetria/page-header';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pesosText } from '@/lib/expenses/pesos';
import { expenseStatusTone } from '@/lib/expenses/status';
import { index as expensesIndex } from '@/routes/tenant/expenses';
import { index } from '@/routes/tenant/expenses/requests';
import type {
    ExpenseApprovalStep,
    ExpenseRequestDetail,
    PortalExpenseLine,
} from '@/types';

/**
 * One request of Gastos in the panel: what it says, each step it went through, its lines (above the policy, what the SAT
 * said of each invoice) and, for accounting or the owner while an advance waits, releasing or rejecting it.
 */
export default function ExpenseRequestPage({
    request,
    approvals,
    lines,
    canDecide,
    ownRequest,
}: {
    request: ExpenseRequestDetail;
    approvals: ExpenseApprovalStep[];
    lines: PortalExpenseLine[];
    canDecide: boolean;
    /** Whether whoever looks asked for it: they never decide it. */
    ownRequest: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const title = `${request.kindLabel} de ${pesosText(request.amount)}`;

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
                        <Badge variant={expenseStatusTone(request.status)}>
                            {request.statusLabel}
                        </Badge>
                    }
                >
                    {canDecide && <RequestActions request={request} />}
                </PageHeader>
                {ownRequest && (
                    <Notice>
                        Tú pediste esta solicitud: la decide otra persona de
                        contabilidad o el dueño de la empresa.
                    </Notice>
                )}
                <RequestFacts request={request} />
                <RequestApprovals approvals={approvals} />
                <PortalRequestLines lines={lines} />
            </div>
        </>
    );
}
