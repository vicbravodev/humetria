import ReviewAmount from '@/components/expenses/review-amount';
import SegmentedBar from '@/components/humetria/segmented-bar';
import { balanceSegments } from '@/lib/expenses/review';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { cn } from '@/lib/utils';
import type { ExpenseBalance } from '@/types';

/**
 * How what was spent stands against what was given (lienzo Revisión, «Cuadre del anticipo»): one bar of what was accepted,
 * what is to review and what would be left over, and its four figures in a grid a hairline apart that goes to one column
 * where two would not fit, never splitting an amount; and what the company paid, apart, when it paid something.
 */
export default function ReviewBalance({
    balance,
    advance,
}: {
    balance: ExpenseBalance;
    advance: boolean;
}) {
    const rest = balance.short
        ? 'Faltaría'
        : advance
          ? 'Sobraría'
          : 'Sin aceptar';
    const cells: [string, string, string | null][] = [
        [advance ? 'Entregado' : 'Pedido', balance.base, null],
        ['Aceptado', balance.accepted, 'bg-chart-1'],
        ['Por revisar', balance.pending, 'bg-chart-2'],
        [rest, balance.rest, balance.short ? null : 'bg-chart-4'],
    ];

    // Never set against what was given (C-27): apart, without a part of the bar.
    if (balance.company !== null) {
        cells.push(['Pagó la empresa', balance.company, null]);
    }

    return (
        <section
            aria-labelledby="review-balance"
            className="@container flex flex-col gap-3.5 overflow-hidden card pt-6"
        >
            <div className="flex flex-wrap items-baseline justify-between gap-3 px-6">
                <h2 id="review-balance" className="text-lg font-semibold">
                    {advance ? 'Cuadre del anticipo' : 'Cuadre del reembolso'}
                </h2>
                <span className="text-meta text-muted-foreground">
                    {balance.reviewed} de {balance.count} revisados
                </span>
            </div>
            <div className="px-6">
                <SegmentedBar
                    label={`Aceptado ${pesosWithCode(balance.accepted)}, por revisar ${pesosWithCode(balance.pending)}, ${rest.toLowerCase()} ${pesosWithCode(balance.rest)}`}
                    segments={balanceSegments(balance)}
                />
            </div>
            <dl className="mt-1.5 grid gap-px border-t bg-border @xl:grid-cols-2">
                {cells.map(([label, amount, tone]) => (
                    <div
                        key={label}
                        className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 bg-card px-6 py-3.5"
                    >
                        <dt className="flex items-center gap-1.5 text-meta whitespace-nowrap text-muted-foreground">
                            {tone !== null && (
                                <span
                                    aria-hidden
                                    className={cn('size-2 rounded-mark', tone)}
                                />
                            )}
                            {label}
                        </dt>
                        <dd>
                            <ReviewAmount amount={amount} />
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}
