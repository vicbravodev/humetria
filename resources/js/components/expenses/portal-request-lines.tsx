import type { ReactNode } from 'react';
import PortalRequestLine from '@/components/expenses/portal-request-line';
import type { PortalExpenseLine } from '@/types';

/** The lines of a request, one under the other, each with what can be done with it; nothing without lines. */
export default function PortalRequestLines({
    lines,
    title = 'Conceptos',
    id = 'expense-lines',
    actions,
}: {
    lines: PortalExpenseLine[];
    title?: string;
    /** The id of its heading, unique in the page. */
    id?: string;
    actions?: (line: PortalExpenseLine) => ReactNode;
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
                    <PortalRequestLine key={line.id} line={line}>
                        {actions?.(line)}
                    </PortalRequestLine>
                ))}
            </ul>
        </section>
    );
}
