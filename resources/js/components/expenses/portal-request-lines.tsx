import type { ReactNode } from 'react';
import type { ReceiptKind } from '@/components/expenses/line-receipts';
import PortalRequestLine from '@/components/expenses/portal-request-line';
import type { PortalExpenseLine } from '@/types';

/** The lines of a request, one under the other, each with what can be done with it; nothing without lines. */
export default function PortalRequestLines({
    lines,
    title = 'Conceptos',
    id = 'expense-lines',
    actions,
    receiptHref,
}: {
    lines: PortalExpenseLine[];
    title?: string;
    /** The id of its heading, unique in the page. */
    id?: string;
    actions?: (line: PortalExpenseLine) => ReactNode;
    /** Where each receipt of a line downloads, for whoever may. */
    receiptHref?: (line: PortalExpenseLine, kind: ReceiptKind) => string;
}) {
    if (lines.length === 0) {
        return null;
    }

    return (
        <section aria-labelledby={id} className="grid gap-3">
            <h2 id={id} className="text-xl font-semibold">
                {title}
            </h2>
            <ul className="divide-y card">
                {lines.map((line) => (
                    <PortalRequestLine
                        key={line.id}
                        line={line}
                        href={
                            receiptHref && ((kind) => receiptHref(line, kind))
                        }
                    >
                        {actions?.(line)}
                    </PortalRequestLine>
                ))}
            </ul>
        </section>
    );
}
