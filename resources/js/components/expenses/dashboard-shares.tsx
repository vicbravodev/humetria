import SegmentedBar from '@/components/humetria/segmented-bar';
import { segmentTone } from '@/lib/chart';
import { pesosText, pesosWithCode } from '@/lib/expenses/pesos';
import { cn } from '@/lib/utils';
import type { ExpenseDashboardShares } from '@/types';

/** Where it was proven the most, by category: the total, one bar split by category and its legend, the largest first. */
export default function DashboardShares({
    shares,
}: {
    shares: ExpenseDashboardShares;
}) {
    return (
        <section
            aria-labelledby="expenses-groups"
            className="@container flex flex-col gap-4 card p-6"
        >
            <div className="flex flex-col gap-1">
                <h2
                    id="expenses-groups"
                    className="text-lg leading-7 font-semibold"
                >
                    Dónde se comprobó más
                </h2>
                <p className="text-muted-foreground">
                    Por categoría, en el periodo y los filtros elegidos.
                </p>
            </div>
            {shares.rows.length === 0 ? (
                <p className="text-meta text-muted-foreground">
                    Nada comprobado en el periodo.
                </p>
            ) : (
                <>
                    <p className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                        <span className="text-muted-foreground">
                            Total comprobado
                        </span>
                        <span className="text-xl font-semibold whitespace-nowrap tabular-nums">
                            {pesosText(shares.total)}
                            {' '}
                            <span className="text-meta font-normal text-muted-foreground">
                                MXN
                            </span>
                        </span>
                    </p>
                    <SegmentedBar
                        label={shares.rows
                            .map((row) => `${row.name} ${row.percent} %`)
                            .join(', ')}
                        segments={shares.rows.map((row) => ({
                            key: row.id,
                            label: row.name,
                            percent: row.percent,
                        }))}
                    />
                    <ol className="flex flex-col">
                        {shares.rows.map((row, index) => (
                            <li
                                key={row.id}
                                className="grid grid-cols-[12px_minmax(0,1fr)_auto] items-center gap-x-3 border-t py-2.5 @md:grid-cols-[12px_minmax(0,1fr)_auto_56px]"
                            >
                                <span
                                    aria-hidden
                                    className={cn(
                                        'size-3 rounded-[3px]',
                                        segmentTone(index),
                                    )}
                                />
                                <span className="min-w-0 break-words">
                                    {row.name}
                                </span>
                                <span className="font-medium whitespace-nowrap tabular-nums">
                                    {pesosWithCode(row.amount)}
                                </span>
                                <span className="col-start-3 text-right text-meta text-muted-foreground tabular-nums @md:col-start-auto">
                                    {row.percent} %
                                </span>
                            </li>
                        ))}
                    </ol>
                </>
            )}
        </section>
    );
}
