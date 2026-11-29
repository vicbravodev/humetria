import type { ReactNode } from 'react';
import LineInvoice from '@/components/expenses/line-invoice';
import LineNote from '@/components/expenses/line-note';
import LineReceipts from '@/components/expenses/line-receipts';
import type { ReceiptKind } from '@/components/expenses/line-receipts';
import LineVerdict from '@/components/expenses/line-verdict';
import { Badge } from '@/components/ui/badge';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { shortDate } from '@/lib/leave/format';
import { companyPaid } from '@/lib/expenses/paid-with';
import type { PortalExpenseLine } from '@/types';

/**
 * A line of a request: category and amount, marked above the cap of the person's policy with why it went past it, in the
 * person's words; what was spent also says its
 * day, what it was and what proves it, that without an invoice it is not deductible, and what accounting said of it (why
 * it rejected it), what the SAT said of its invoice, and its total when the line claims only part of it; the person also
 * reads what was read of the invoice (who issued it, its folio fiscal). Its receipts are files to download where `href` says. What can be done with it goes under it.
 */
export default function PortalRequestLine({
    line,
    href,
    children,
}: {
    line: PortalExpenseLine;
    href?: ((kind: ReceiptKind) => string) | undefined;
    children?: ReactNode;
}) {
    const rejected = line.phase === 'actual' && line.status === 'rejected';

    return (
        <li className="grid gap-1 p-4 text-base">
            <span className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                <span className="flex flex-wrap items-center gap-2">
                    {line.category}
                    {line.exceedsPolicy && (
                        <Badge variant="warning">Excede la política</Badge>
                    )}
                    <LineVerdict line={line} />
                </span>
                <span className="font-semibold tabular-nums">
                    {pesosWithCode(line.amount)}
                </span>
            </span>
            {line.spentOn !== null && (
                <span className="text-sm text-muted-foreground">
                    {shortDate(line.spentOn)}
                    {line.description !== null && ` · ${line.description}`}
                </span>
            )}
            <LineNote label="Pagado con:" text={companyPaid(line.paidWith)} />
            <LineNote label="Por qué se pasó:" text={line.overrunReason} />
            {line.invoice !== undefined && line.invoice !== null ? (
                <LineInvoice invoice={line.invoice} />
            ) : (
                line.invoiceTotal !== null && (
                    <span className="text-sm text-muted-foreground">
                        De una factura por {pesosWithCode(line.invoiceTotal)}
                    </span>
                )
            )}
            <LineReceipts line={line} href={href} />
            <LineNote
                label="Motivo:"
                text={rejected ? line.rejectionReason : null}
            />
            {children}
        </li>
    );
}
