import { shortDate } from '@/lib/leave/format';
import type { ExpenseReversal } from '@/types';

const undoneAt = new Intl.DateTimeFormat('es-MX', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'America/Mexico_City',
});

/**
 * The history of what accounting undid of its decisions on a request (lienzo AjDeshacer, C-29), the first first: what,
 * who and when, the day it had been decided and why. Only accounting reads it: the person never sees the reason.
 */
export default function RequestHistory({
    reversals,
}: {
    reversals: ExpenseReversal[];
}) {
    if (reversals.length === 0) {
        return null;
    }

    return (
        <section aria-labelledby="expense-history" className="grid gap-3">
            <h2 id="expense-history" className="text-h3">
                Historial
            </h2>
            <ol className="divide-y card">
                {reversals.map((reversal) => (
                    <li
                        key={reversal.id}
                        className="grid gap-1 p-4 sm:grid-cols-[minmax(0,10rem)_1fr] sm:gap-x-4"
                    >
                        <span className="text-sm text-muted-foreground">
                            {undoneAt.format(new Date(reversal.undoneAt))}
                        </span>
                        <span className="grid gap-1">
                            <span>
                                {reversal.who} deshizo: {reversal.what}, del{' '}
                                {shortDate(reversal.decidedOn)}
                            </span>
                            <span className="text-base text-muted-foreground">
                                Motivo: {reversal.reason}
                            </span>
                        </span>
                    </li>
                ))}
            </ol>
        </section>
    );
}
