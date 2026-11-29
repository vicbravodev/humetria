import { useState } from 'react';
import LineRejectForm from '@/components/expenses/line-reject-form';
import ReviewAccept from '@/components/expenses/review-accept';
import ReviewTaxes from '@/components/expenses/review-taxes';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { paidWithText } from '@/lib/expenses/paid-with';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { satLabel, satTone } from '@/lib/expenses/sat';
import type { ReviewExpenseLine } from '@/types';

const checkedAt = new Intl.DateTimeFormat('es-MX', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'America/Mexico_City',
});

/**
 * Beside the receipt in the viewer (lienzo RevisiónVisor): what the SAT answered and when, who issued the invoice, its RFC
 * and folio fiscal, its total against what is claimed, the taxes of the invoice, and, while it waits for accounting, its answer.
 */
export default function ReviewViewerSide({
    target,
    line,
    canReview,
}: {
    target: { tenant: string; expenseRequest: string; line: string };
    line: ReviewExpenseLine;
    canReview: boolean;
}) {
    const [rejecting, setRejecting] = useState(false);
    const facts = factsOf(line);

    return (
        <aside
            aria-label="Datos del comprobante"
            className="flex flex-col gap-5 overflow-auto border-t p-6 md:border-t-0 md:border-l"
        >
            {/* C-10: an invoice the SAT was not asked about (the check is off) carries no mark at all. */}
            {(line.sat !== null || !line.deductible) && (
                <div className="flex flex-col gap-1.5">
                    <span className="text-caption text-muted-foreground uppercase">
                        Validación del SAT
                    </span>
                    {line.sat === null ? (
                        <span className="text-meta text-muted-foreground">
                            Sin factura: no se consulta al SAT.
                        </span>
                    ) : (
                        <>
                            <Badge
                                variant={satTone(line.sat)}
                                className="self-start"
                            >
                                {satLabel(line.sat)}
                            </Badge>
                            {line.satCheckedAt !== null && (
                                <span className="text-meta text-muted-foreground">
                                    Consultado el{' '}
                                    {checkedAt.format(
                                        new Date(line.satCheckedAt),
                                    )}
                                </span>
                            )}
                        </>
                    )}
                </div>
            )}
            <dl className="grid grid-cols-[minmax(0,7rem)_1fr] gap-x-3 gap-y-2 text-sm">
                {facts.map(([label, value]) => (
                    <div key={label} className="contents">
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="break-all tabular-nums">{value}</dd>
                    </div>
                ))}
            </dl>
            {line.taxes !== null && <ReviewTaxes taxes={line.taxes} />}
            {canReview && line.status === 'pending' && (
                <div className="mt-auto flex flex-wrap justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setRejecting(true)}
                        className="max-sm:h-11"
                    >
                        Rechazar
                    </Button>
                    <ReviewAccept target={target} line={line} whole />
                    <LineRejectForm
                        target={target}
                        category={line.category}
                        open={rejecting}
                        onOpenChange={setRejecting}
                    />
                </div>
            )}
        </aside>
    );
}

/** Who issued the invoice, its RFC, folio fiscal and total (when it has one), against what is claimed, how it was paid and what was recognized. */
function factsOf(line: ReviewExpenseLine): [string, string][] {
    return [
        ...(line.invoice === null || line.invoice === undefined
            ? []
            : ([
                  ['Emisor', line.invoice.issuer ?? 'Sin nombre en la factura'],
                  ['RFC', line.invoice.rfc],
                  ['Folio fiscal', line.invoice.uuid],
                  ['Total factura', pesosWithCode(line.invoice.total)],
              ] satisfies [string, string][])),
        ['Se reclama', pesosWithCode(line.amount)],
        ['Pagado con', paidWithText(line.paidWith)],
        ...(line.accepted === null
            ? []
            : ([['Reconocido', pesosWithCode(line.accepted)]] satisfies [
                  string,
                  string,
              ][])),
    ];
}
