import { useState } from 'react';
import PortalCaptureExpense from '@/components/expenses/portal-capture-expense';
import PortalPendingFix, {
    type PendingFixContext,
} from '@/components/expenses/portal-pending-fix';
import PortalPendingList from '@/components/expenses/portal-pending-list';
import PortalPendingMoney from '@/components/expenses/portal-pending-money';
import PortalReceiptSheet from '@/components/expenses/portal-receipt-sheet';
import { PENDING_RECEIPT, usePortalReceipt } from '@/hooks/use-portal-receipt';
import { receipt as attach } from '@/routes/portal/expenses/pending';
import type { PortalPendingExpense } from '@/types';

/**
 * «Por enviar» in «Mis gastos» (lienzo GV2Portal): how much the person keeps to ask for later and its parts, each expense
 * (a row opens it, `openId`), and «Agregar gasto» while Gastos is on. The receipt of an expense opened goes in its own sheet,
 * as the camera or the files gave it.
 */
export default function PortalPending({
    context,
    pending,
    open,
}: {
    context: PendingFixContext;
    pending: PortalPendingExpense[];
    open: { id: string | null; onOpen: (id: string | null) => void };
}) {
    const receipt = usePortalReceipt();
    const [target, setTarget] = useState<PortalPendingExpense | null>(null);
    const opened = pending.find((expense) => expense.id === open.id) ?? null;

    return (
        <>
            {pending.length > 0 && <PortalPendingMoney pending={pending} />}
            <PortalPendingList pending={pending} onOpen={open.onOpen} />
            {context.canAsk && (
                <PortalCaptureExpense
                    slug={context.slug}
                    today={context.today}
                    categories={context.categories}
                    policy={context.policy}
                />
            )}
            {opened !== null && (
                <PortalPendingFix
                    key={opened.id}
                    context={context}
                    expense={opened}
                    onClose={() => open.onOpen(null)}
                    onReceipt={(file) => {
                        setTarget(opened);
                        open.onOpen(null);
                        if (file === null) {
                            receipt.start(true);
                        } else {
                            receipt.take(file);
                        }
                    }}
                />
            )}
            {target !== null && (
                <PortalReceiptSheet
                    title={`Comprobante de ${target.category}`}
                    description="Se guarda con el gasto en «Por enviar»."
                    form={attach.form({
                        tenant: context.slug,
                        pending: target.id,
                    })}
                    submit="Guardar comprobante"
                    receipt={receipt}
                    names={PENDING_RECEIPT}
                />
            )}
        </>
    );
}
