import { Head, setLayoutProps } from '@inertiajs/react';
import PortalRequestLines from '@/components/expenses/portal-request-lines';
import RequestActions from '@/components/expenses/request-actions';
import RequestApprovals from '@/components/expenses/request-approvals';
import RequestConfirmReturn from '@/components/expenses/request-confirm-return';
import RequestFacts from '@/components/expenses/request-facts';
import RequestHistory from '@/components/expenses/request-history';
import RequestPay from '@/components/expenses/request-pay';
import RequestResolveOverdue from '@/components/expenses/request-resolve-overdue';
import RequestSettlement from '@/components/expenses/request-settlement';
import RequestUndo from '@/components/expenses/request-undo';
import ReviewContext from '@/components/expenses/review-context';
import ReviewWorkspace from '@/components/expenses/review-workspace';
import RequestNotices from '@/components/expenses/request-notices';
import PageHeader from '@/components/humetria/page-header';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { expenseStatusTone } from '@/lib/expenses/status';
import { index as expensesIndex } from '@/routes/tenant/expenses';
import { index } from '@/routes/tenant/expenses/requests';
import type {
    ExpenseApprovalStep,
    ExpenseBalance,
    ExpenseRequestDetail,
    ExpenseRequestUndo,
    ExpenseReversal,
    ReviewExpenseLine,
} from '@/types';
import { NAV_GROUPS } from '@/lib/nav-groups';

type ExpenseRequestPageProps = {
    request: ExpenseRequestDetail;
    approvals: ExpenseApprovalStep[];
    lines: ReviewExpenseLine[];
    /** How what was spent stands against what was given or asked; null without anything spent. */
    balance: ExpenseBalance | null;
    /** Today in Mexico City, Y-m-d: the days left to prove it count from it. */
    today: string;
    canDecide: boolean;
    canReview: boolean;
    canConfirmReturn: boolean;
    canPay: boolean;
    /** An advance not proven by its day: accounting records how it was resolved. */
    canResolveOverdue: boolean;
    /** To accounting, what it can still undo of its decision on the request as a whole (C-29); null otherwise. */
    undo: ExpenseRequestUndo | null;
    /** To accounting, what it undid of its decisions, with who, when and why (C-29); empty for anyone else. */
    reversals: ExpenseReversal[];
    /** Whether whoever looks asked for it: they never decide it. */
    ownRequest: boolean;
    /** Whether no active person of the company has the email of whoever looks: they decide nothing at accounting. */
    unlinked: boolean;
};

/**
 * One request of Gastos in the panel (lienzo Revisión): who asked and where they work, its days, who approved it and until
 * when it is to be proven; what was spent, reviewed receipt by receipt beside its balance (its file, what the automatic
 * review says, accepting it whole or up to its cap); then each step it went through and what was estimated. For accounting
 * or the owner also: releasing or rejecting an advance that waits, confirming the return of what was left over, recording
 * how an overdue advance was resolved, and marking a reimbursement paid; undoing a decision of its own with a reason, and
 * the history of what it undid (C-29).
 */
export default function ExpenseRequestPage({
    request,
    approvals,
    lines,
    balance,
    today,
    canDecide,
    canReview,
    canConfirmReturn,
    canPay,
    canResolveOverdue,
    undo,
    reversals,
    ownRequest,
    unlinked,
}: ExpenseRequestPageProps) {
    const tenantSlug = useTenantSlug();
    const asked = `${request.kindLabel} de ${pesosWithCode(request.amount)}`;
    const title = request.project ?? request.reason;
    const actual = lines.filter((line) => line.phase === 'actual');

    setLayoutProps({
        breadcrumbs: [
            { title: NAV_GROUPS.pay },
            { title: 'Gastos', href: expensesIndex.url(tenantSlug) },
            { title: 'Solicitudes', href: index.url(tenantSlug) },
            { title: request.name },
        ],
    });

    return (
        <>
            <Head title={`${asked} · ${request.name}`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    caption={`${asked} · ${request.name}`}
                    title={title}
                    description={
                        canReview
                            ? `Revisa cada comprobante. Lo que rechaces vuelve a ${request.name} con tu motivo y la solicitud sigue viva mientras lo corrige.`
                            : undefined
                    }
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
                    {undo !== null && (
                        <RequestUndo request={request} undo={undo} />
                    )}
                </PageHeader>
                <RequestNotices ownRequest={ownRequest} unlinked={unlinked} />
                <RequestSettlement request={request} lines={actual} />
                <ReviewContext
                    request={request}
                    approvals={approvals}
                    today={today}
                />
                {balance !== null && actual.length > 0 && (
                    <ReviewWorkspace
                        request={request}
                        lines={actual}
                        balance={balance}
                        canReview={canReview}
                    />
                )}
                <RequestFacts request={request} />
                <RequestApprovals approvals={approvals} />
                <RequestHistory reversals={reversals} />
                <PortalRequestLines
                    lines={lines.filter((line) => line.phase === 'estimate')}
                    title="Conceptos estimados"
                    id="expense-estimates"
                />
            </div>
        </>
    );
}
