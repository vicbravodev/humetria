import PortalAddExpense from '@/components/expenses/portal-add-expense';
import PortalLineFix from '@/components/expenses/portal-line-fix';
import PortalNothingSpent from '@/components/expenses/portal-nothing-spent';
import PortalProveHead from '@/components/expenses/portal-prove-head';
import PortalProveMoney from '@/components/expenses/portal-prove-money';
import PortalRequestError from '@/components/expenses/portal-request-error';
import PortalSpentList from '@/components/expenses/portal-spent-list';
import PortalWhatNow from '@/components/expenses/portal-what-now';
import type {
    ExpenseOption,
    PortalExpenseDetail,
    PortalExpenseLine,
    PortalNoInvoice,
} from '@/types';

/**
 * Proving an advance whose money was given (lienzos PortalComprobar, PortalNoGaste, PortalVencido): how much is proven and
 * what is left, each expense with its state, and the camera first to add another; before adding any, «No gasté nada». Past
 * its day it says so first, and what to do.
 */
export default function PortalProveScreen({
    slug,
    request,
    lines,
    today,
    categories,
    noInvoice,
}: {
    slug: string;
    request: PortalExpenseDetail;
    lines: PortalExpenseLine[];
    today: string;
    categories: ExpenseOption[];
    noInvoice: PortalNoInvoice | null;
}) {
    const spent = lines.filter((line) => line.phase === 'actual');

    return (
        <>
            <PortalProveHead request={request} empty={spent.length === 0} />
            <PortalRequestError />
            {spent.length === 0 && !request.overdue ? (
                <PortalNothingSpent slug={slug} requestId={request.id} />
            ) : (
                <PortalProveMoney
                    released={request.released}
                    lines={lines}
                    overdue={request.overdue}
                    pendingLabel="Por enviar"
                />
            )}
            {request.overdue && (
                <PortalWhatNow>
                    Aún puede subir sus comprobantes y enviarlos. Si ya no los
                    tiene, hable con contabilidad para devolver lo que no
                    comprobó.
                </PortalWhatNow>
            )}
            <PortalSpentList
                id="expense-proof"
                title={`Sus gastos · ${spent.length}`}
                slug={slug}
                requestId={request.id}
                lines={spent}
                pendingLabel="Por enviar"
                actions={(line) => (
                    <PortalLineFix
                        slug={slug}
                        requestId={request.id}
                        line={line}
                    />
                )}
            />
            <PortalAddExpense
                slug={slug}
                requestId={request.id}
                today={today}
                categories={categories}
                noInvoice={noInvoice}
            />
        </>
    );
}
