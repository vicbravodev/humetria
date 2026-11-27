import { Badge } from '@/components/ui/badge';
import { pesosText } from '@/lib/expenses/pesos';
import { shortDate } from '@/lib/leave/format';
import type { PortalExpenseLine } from '@/types';

const RECEIPT_NAMES: Record<PortalExpenseLine['receipts'][number], string> = {
    xml: 'Factura (XML)',
    pdf: 'PDF',
    photo: 'Foto',
};

/**
 * A line of a request: category and amount, marked above the cap of the person's policy; what was spent also says its
 * day, what it was and what proves it, and that without an invoice it is not deductible.
 */
export default function PortalRequestLine({
    line,
}: {
    line: PortalExpenseLine;
}) {
    return (
        <li className="grid gap-1 p-4 text-base">
            <span className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                <span className="flex flex-wrap items-center gap-2">
                    {line.category}
                    {line.exceedsPolicy && (
                        <Badge variant="secondary">Excede la política</Badge>
                    )}
                </span>
                <span className="font-semibold tabular-nums">
                    {pesosText(line.amount)}
                </span>
            </span>
            {line.spentOn !== null && (
                <span className="text-sm text-muted-foreground">
                    {shortDate(line.spentOn)}
                    {line.description !== null && ` · ${line.description}`}
                </span>
            )}
            {line.receipts.length > 0 && (
                <span className="flex flex-wrap items-center gap-2">
                    {line.receipts.map((receipt) => (
                        <Badge key={receipt} variant="outline">
                            {RECEIPT_NAMES[receipt]}
                        </Badge>
                    ))}
                    {!line.deductible && (
                        <Badge variant="secondary">No deducible</Badge>
                    )}
                </span>
            )}
        </li>
    );
}
