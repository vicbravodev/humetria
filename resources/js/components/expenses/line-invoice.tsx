import { pesosWithCode } from '@/lib/expenses/pesos';
import type { ExpenseLineInvoice } from '@/types';

/** What was read of the invoice of a line: who issued it and its RFC, its folio fiscal and its total. */
export default function LineInvoice({
    invoice,
}: {
    invoice: ExpenseLineInvoice;
}) {
    return (
        <dl className="grid gap-x-4 gap-y-0.5 text-sm text-muted-foreground sm:grid-cols-[auto_1fr]">
            <dt>Emisor</dt>
            <dd className="break-words text-foreground">
                {invoice.issuer ?? 'Sin nombre en la factura'} · RFC{' '}
                {invoice.rfc}
            </dd>
            <dt>Folio fiscal</dt>
            <dd className="font-mono text-caption break-all text-foreground sm:text-sm">
                {invoice.uuid}
            </dd>
            <dt>Total de la factura</dt>
            <dd className="text-foreground tabular-nums">
                {pesosWithCode(invoice.total)}
            </dd>
        </dl>
    );
}
