import PortalAddExpense from '@/components/expenses/portal-add-expense';
import PortalLineFix from '@/components/expenses/portal-line-fix';
import PortalNothingSpent from '@/components/expenses/portal-nothing-spent';
import PortalProveHead from '@/components/expenses/portal-prove-head';
import PortalProveMoney from '@/components/expenses/portal-prove-money';
import PortalReceiptSheet from '@/components/expenses/portal-receipt-sheet';
import PortalRequestError from '@/components/expenses/portal-request-error';
import PortalSpentList from '@/components/expenses/portal-spent-list';
import PortalWhatNow from '@/components/expenses/portal-what-now';
import { usePortalReceipt } from '@/hooks/use-portal-receipt';
import { receipt as attach } from '@/routes/portal/expenses/lines';
import { useState } from 'react';
import type {
    ExpenseOption,
    PortalExpenseDetail,
    PortalExpenseLine,
    PortalPolicy,
} from '@/types';

/**
 * Proving an advance whose money was given (lienzos PortalComprobar, PortalNoGaste, PortalVencido, GV2Anticipo): how much
 * is proven and what is left, each expense with its state and the receipt it still waits for, and the camera first to add
 * another; before adding any, «No gasté nada». Past its day it says so first, and what to do.
 */
export default function PortalProveScreen({
    slug,
    request,
    lines,
    today,
    categories,
    policy,
}: {
    slug: string;
    request: PortalExpenseDetail;
    lines: PortalExpenseLine[];
    today: string;
    categories: ExpenseOption[];
    policy: PortalPolicy;
}) {
    const spent = lines.filter((line) => line.phase === 'actual');
    const receipt = usePortalReceipt();
    const [target, setTarget] = useState<PortalExpenseLine | null>(null);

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
                    pendingLabel="Agregado"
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
                title={`Gastos del anticipo · ${spent.length}`}
                slug={slug}
                requestId={request.id}
                lines={spent}
                pendingLabel={null}
                actions={(line, close) => (
                    <PortalLineFix
                        slug={slug}
                        requestId={request.id}
                        line={line}
                        onReceipt={(file) => {
                            setTarget(line);
                            close();
                            if (file === null) {
                                receipt.start(true);
                            } else {
                                receipt.take(file);
                            }
                        }}
                    />
                )}
            />
            <PortalAddExpense
                slug={slug}
                requestId={request.id}
                today={today}
                categories={categories}
                policy={policy}
            />
            {target !== null && (
                <PortalReceiptSheet
                    title={`Comprobante de ${target.category}`}
                    description="Se agrega a este gasto del anticipo."
                    form={attach.form({
                        tenant: slug,
                        request: request.id,
                        line: target.id,
                    })}
                    submit="Agregar comprobante"
                    receipt={receipt}
                />
            )}
        </>
    );
}
