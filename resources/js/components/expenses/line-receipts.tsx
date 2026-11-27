import { Download } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { satLabel, satWarns } from '@/lib/expenses/sat';
import type { PortalExpenseLine } from '@/types';

export type ReceiptKind = PortalExpenseLine['receipts'][number];

const RECEIPT_NAMES: Record<ReceiptKind, string> = {
    xml: 'Factura (XML)',
    pdf: 'PDF',
    photo: 'Foto',
};

/**
 * What proves a line, each a file to download where whoever looks may (`href`), that without an invoice it is not
 * deductible, and, for whoever decides, what the SAT said.
 */
export default function LineReceipts({
    line,
    href,
}: {
    line: PortalExpenseLine;
    href?: ((kind: ReceiptKind) => string) | undefined;
}) {
    if (line.receipts.length === 0) {
        return null;
    }

    return (
        <span className="flex flex-wrap items-center gap-2">
            {line.receipts.map((receipt) =>
                href === undefined ? (
                    <Badge key={receipt} variant="outline">
                        {RECEIPT_NAMES[receipt]}
                    </Badge>
                ) : (
                    <Button
                        key={receipt}
                        variant="outline"
                        size="sm"
                        className="max-sm:h-11"
                        asChild
                    >
                        <a
                            href={href(receipt)}
                            download
                            aria-label={`Descargar ${RECEIPT_NAMES[receipt]}`}
                        >
                            <Download aria-hidden="true" />
                            {RECEIPT_NAMES[receipt]}
                        </a>
                    </Button>
                ),
            )}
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
