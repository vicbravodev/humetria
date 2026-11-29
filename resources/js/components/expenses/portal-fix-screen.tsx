import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import PortalCancel from '@/components/expenses/portal-cancel';
import PortalFixCard from '@/components/expenses/portal-fix-card';
import PortalOverdueNotice from '@/components/expenses/portal-overdue-notice';
import PortalReceiptSheet from '@/components/expenses/portal-receipt-sheet';
import PortalRequestError from '@/components/expenses/portal-request-error';
import PortalScreenHead from '@/components/expenses/portal-screen-head';
import PortalSpentList from '@/components/expenses/portal-spent-list';
import { usePortalReceipt } from '@/hooks/use-portal-receipt';
import { pesosText } from '@/lib/expenses/pesos';
import { countOf } from '@/lib/plural';
import { receipt as replace } from '@/routes/portal/expenses/lines';
import type { PortalExpenseDetail, PortalExpenseLine } from '@/types';

/**
 * A request with receipts accounting rejected (lienzo PortalRechazo): its title says what to do, each rejected one with what
 * accounting said and the way to fix it; what was already accepted waits folded at the foot.
 */
export default function PortalFixScreen({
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
    const receipt = usePortalReceipt();
    const [target, setTarget] = useState<PortalExpenseLine | null>(null);
    const spent = lines.filter((line) => line.phase === 'actual');
    const rejected = spent.filter((line) => line.status === 'rejected');
    const accepted = spent.filter((line) => line.status === 'accepted');
    const reviewing = spent.filter((line) => line.status === 'pending');

    return (
        <>
            <PortalScreenHead
                title={`Corrija ${countOf(rejected.length, 'comprobante', 'comprobantes')}`}
                subtitle={`${request.kindLabel} de ${pesosText(request.amount)} · ${request.reason}`}
            />
            {request.overdue && request.proofDueOn !== null && (
                <PortalOverdueNotice dueOn={request.proofDueOn} />
            )}
            <PortalRequestError />
            <ul aria-label="Comprobantes rechazados" className="grid gap-3">
                {rejected.map((line) => (
                    <PortalFixCard
                        key={line.id}
                        slug={slug}
                        requestId={request.id}
                        line={line}
                        onPhoto={(file) => {
                            setTarget(line);
                            receipt.take(file);
                        }}
                        onInvoice={() => {
                            setTarget(line);
                            receipt.start(true);
                        }}
                    />
                ))}
            </ul>
            <PortalSpentList
                id="expense-reviewing"
                title={`En revisión · ${reviewing.length}`}
                slug={slug}
                requestId={request.id}
                lines={reviewing}
                pendingLabel="En revisión"
            />
            {accepted.length > 0 && (
                <details className="group grid gap-3">
                    <summary className="flex min-h-12 cursor-pointer list-none items-center gap-1.5 text-caption font-medium tracking-wide text-muted-foreground uppercase [&::-webkit-details-marker]:hidden">
                        <ChevronRight
                            aria-hidden
                            className="size-4 transition-transform duration-fast ease-out group-open:rotate-90"
                        />
                        Ya aceptados · {accepted.length}
                    </summary>
                    <PortalSpentList
                        id="expense-accepted"
                        slug={slug}
                        requestId={request.id}
                        lines={accepted}
                        pendingLabel="En revisión"
                    />
                </details>
            )}
            {canCancel && (
                <PortalCancel
                    slug={slug}
                    requestId={request.id}
                    given={request.kind === 'advance'}
                />
            )}
            {target !== null && (
                <PortalReceiptSheet
                    title={`Reemplazar comprobante de ${target.category}`}
                    description="Contabilidad lo revisará de nuevo."
                    form={replace.form({
                        tenant: slug,
                        request: request.id,
                        line: target.id,
                    })}
                    submit="Reemplazar"
                    receipt={receipt}
                />
            )}
        </>
    );
}
