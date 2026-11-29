import PortalCancel from '@/components/expenses/portal-cancel';
import PortalRequestError from '@/components/expenses/portal-request-error';
import PortalRequestLines from '@/components/expenses/portal-request-lines';
import PortalRequestSummary from '@/components/expenses/portal-request-summary';
import { file } from '@/routes/portal/expenses/lines';
import type { PortalExpenseDetail, PortalExpenseLine } from '@/types';

/** A request once nothing waits on the person: what was asked for, where it stands, and each of its lines with its receipts. */
export default function PortalRequestDetail({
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
    const advance = request.kind === 'advance';

    return (
        <>
            <PortalRequestSummary request={request} />
            <PortalRequestError />
            <PortalRequestLines
                lines={lines.filter((line) => line.phase === 'estimate')}
                title="Conceptos estimados"
            />
            <PortalRequestLines
                lines={lines.filter((line) => line.phase === 'actual')}
                title={advance ? 'Comprobación' : 'Conceptos'}
                id={advance ? 'expense-proof' : 'expense-lines'}
                receiptHref={(line, kind) =>
                    file.url(
                        { tenant: slug, request: request.id, line: line.id },
                        { query: { kind } },
                    )
                }
            />
            {canCancel && (
                <PortalCancel
                    slug={slug}
                    requestId={request.id}
                    given={advance && request.status === 'in_review'}
                />
            )}
        </>
    );
}
