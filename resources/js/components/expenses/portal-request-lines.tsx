import PortalRequestLine from '@/components/expenses/portal-request-line';
import type { PortalExpenseLine } from '@/types';

/** The lines of a request, one under the other. */
export default function PortalRequestLines({
    lines,
}: {
    lines: PortalExpenseLine[];
}) {
    return (
        <section aria-labelledby="expense-lines" className="grid gap-3">
            <h2 id="expense-lines" className="text-xl font-semibold">
                Conceptos
            </h2>
            <ul className="divide-y card">
                {lines.map((line) => (
                    <PortalRequestLine key={line.id} line={line} />
                ))}
            </ul>
        </section>
    );
}
