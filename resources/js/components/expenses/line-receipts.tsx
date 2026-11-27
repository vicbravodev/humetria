import { Badge } from '@/components/ui/badge';
import { satLabel, satWarns } from '@/lib/expenses/sat';
import type { PortalExpenseLine } from '@/types';

const RECEIPT_NAMES: Record<PortalExpenseLine['receipts'][number], string> = {
    xml: 'Factura (XML)',
    pdf: 'PDF',
    photo: 'Foto',
};

/** What proves a line, that without an invoice it is not deductible, and, for whoever decides, what the SAT said. */
export default function LineReceipts({ line }: { line: PortalExpenseLine }) {
    if (line.receipts.length === 0) {
        return null;
    }

    return (
        <span className="flex flex-wrap items-center gap-2">
            {line.receipts.map((receipt) => (
                <Badge key={receipt} variant="outline">
                    {RECEIPT_NAMES[receipt]}
                </Badge>
            ))}
            {!line.deductible && (
                <Badge variant="secondary">No deducible</Badge>
            )}
            {line.sat !== undefined && line.sat !== null && (
                <Badge variant={satWarns(line.sat) ? 'destructive' : 'outline'}>
                    {satLabel(line.sat)}
                </Badge>
            )}
        </span>
    );
}
