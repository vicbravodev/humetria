import { Download } from 'lucide-react';
import LineNote from '@/components/expenses/line-note';
import Notice from '@/components/humetria/notice';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { shortDate } from '@/lib/leave/format';
import { file } from '@/routes/portal/expenses/pending';
import type { PortalPendingExpense } from '@/types';

/**
 * All that is known of an expense kept to ask for later: its day and what it was, whether it goes past the policy and why,
 * who issued its invoice and its total, and its photo or PDF to open (never the XML); or that it still waits for its receipt.
 */
export default function PortalPendingFacts({
    slug,
    expense,
}: {
    slug: string;
    expense: PortalPendingExpense;
}) {
    const download = expense.receipt === 'pdf' || expense.receipt === 'photo';

    return (
        <div className="grid gap-2 text-base">
            <p className="text-sm text-muted-foreground">
                {shortDate(expense.spentOn)}
                {expense.description !== null && ` · ${expense.description}`}
            </p>
            {expense.exceedsPolicy && (
                <div>
                    <Badge variant="warning">Excede la política</Badge>
                </div>
            )}
            <LineNote label="Por qué se pasó:" text={expense.overrunReason} />
            {expense.invoice !== null && (
                <p className="text-sm text-muted-foreground">
                    Factura de{' '}
                    {expense.invoice.issuer ?? 'un emisor sin nombre'} por{' '}
                    {pesosWithCode(expense.invoice.total)}
                </p>
            )}
            {expense.receipt === null && (
                <Notice>
                    Falta comprobante. Agréguelo cuando lo tenga: para pedir el
                    reembolso, hace falta.
                </Notice>
            )}
            {download && (
                <Button variant="outline" className="h-12 w-full" asChild>
                    <a
                        href={file.url(
                            { tenant: slug, pending: expense.id },
                            { query: { kind: expense.receipt } },
                        )}
                        target="_blank"
                        rel="noopener"
                    >
                        <Download aria-hidden="true" />
                        Ver comprobante
                    </a>
                </Button>
            )}
        </div>
    );
}
