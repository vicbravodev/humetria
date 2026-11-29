import BarMeter from '@/components/humetria/bar-meter';
import { overCapNotes, spentByCategory } from '@/lib/expenses/case';
import { mxnText } from '@/lib/mxn';
import { countOf } from '@/lib/plural';
import type { PortalExpenseLine } from '@/types';

/**
 * «En qué se fue» (lienzo FaltoDinero): what was accepted by category, each bar against the largest, and what the person
 * wrote of the receipts that went over their cap. Nothing without anything accepted.
 */
export default function CaseSpending({
    lines,
    name,
}: {
    lines: PortalExpenseLine[];
    /** How the page names the person: «Diego». */
    name: string;
}) {
    const rows = spentByCategory(lines);
    const notes = overCapNotes(lines);
    const accepted = lines.filter(
        (line) => line.phase === 'actual' && line.status === 'accepted',
    ).length;

    if (rows.length === 0) {
        return null;
    }

    return (
        <section
            aria-labelledby="case-spending"
            className="@container flex min-w-0 flex-col gap-3.5 card p-6"
        >
            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <h2 id="case-spending" className="text-lg font-semibold">
                    En qué se fue
                </h2>
                <span className="text-meta text-muted-foreground">
                    {countOf(
                        accepted,
                        'comprobante aceptado',
                        'comprobantes aceptados',
                    )}
                </span>
            </div>
            <ul className="flex flex-col gap-3">
                {rows.map((row, index) => (
                    <li
                        key={row.category}
                        className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1.5 @md:grid-cols-[150px_minmax(0,1fr)_auto]"
                    >
                        <span className="min-w-0 break-words">
                            {row.category}
                        </span>
                        <span className="text-right whitespace-nowrap tabular-nums @md:order-last">
                            {mxnText(row.cents)}
                        </span>
                        <BarMeter
                            percent={row.percent}
                            index={index}
                            tooltip={`${row.category}: ${mxnText(row.cents)} MXN`}
                            className="col-span-2 @md:col-span-1"
                        />
                    </li>
                ))}
            </ul>
            {notes.length > 0 && (
                <div className="flex flex-col gap-1 border-t pt-3 text-meta text-muted-foreground">
                    <p>Lo que escribió {name} de lo que pasó el tope:</p>
                    <ul className="flex flex-col gap-0.5">
                        {notes.map((note) => (
                            <li key={note} className="break-words">
                                {note}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}
