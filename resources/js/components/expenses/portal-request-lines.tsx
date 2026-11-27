import { Badge } from '@/components/ui/badge';
import { pesosText } from '@/lib/expenses/pesos';
import type { PortalExpenseLine } from '@/types';

/** The lines of a request: category and amount, and the ones above the cap of the person's policy, marked. */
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
                    <li
                        key={line.id}
                        className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 p-4 text-base"
                    >
                        <span className="flex flex-wrap items-center gap-2">
                            {line.category}
                            {line.exceedsPolicy && (
                                <Badge variant="secondary">
                                    Excede la política
                                </Badge>
                            )}
                        </span>
                        <span className="font-semibold tabular-nums">
                            {pesosText(line.amount)}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}
