import ReviewAmount from '@/components/expenses/review-amount';
import SegmentedBar from '@/components/humetria/segmented-bar';
import { mxnText } from '@/lib/mxn';

/** «2100.00» for 210,000 cents: what ReviewAmount writes. */
function plain(cents: number): string {
    return (cents / 100).toFixed(2);
}

/** A bar on the common scale: the part both share, what it has over the other, and the empty rest. */
function segmentsOf(
    value: number,
    common: number,
    scale: number,
): [string, number, string][] {
    return [
        ['common', common, 'bg-chart-1'],
        ['over', value - common, 'bg-chart-4'],
        ['rest', scale - value, 'bg-transparent'],
    ];
}

/**
 * What was given against what was proven and accepted (lienzo FaltoDinero): two bars on one scale, the part they share in the
 * jade of the charts and what one has over the other in its own color, and under them what that difference is. Each label
 * goes over its bar where a row would not fit.
 */
export default function CaseCompare({
    given,
    proven,
    gap,
}: {
    given: number;
    proven: number;
    gap: { label: string; cents: number };
}) {
    const scale = Math.max(given, proven, 1);
    const common = Math.min(given, proven);
    const rows: [string, number][] = [
        ['Se le entregó', given],
        ['Comprobó y se aceptó', proven],
    ];

    return (
        <div className="@container flex flex-col gap-3 border-t p-6">
            {rows.map(([label, value]) => (
                <div
                    key={label}
                    className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 @lg:grid-cols-[170px_minmax(0,1fr)_auto]"
                >
                    <span className="text-muted-foreground">{label}</span>
                    <span className="text-right @lg:order-last">
                        <ReviewAmount amount={plain(value)} />
                    </span>
                    <div className="col-span-2 @lg:col-span-1">
                        <SegmentedBar
                            label={`${label} ${mxnText(value)} MXN`}
                            segments={segmentsOf(value, common, scale)
                                .filter(([, part]) => part > 0)
                                .map(([key, part, tone]) => ({
                                    key,
                                    label: key === 'over' ? gap.label : label,
                                    percent: String((part / scale) * 100),
                                    tone,
                                }))}
                        />
                    </div>
                </div>
            ))}
            <p className="flex flex-wrap items-center justify-end gap-x-2 gap-y-1 text-sm">
                <span
                    aria-hidden
                    className="size-2.5 rounded-mark bg-chart-4"
                />
                <span>{gap.label}</span>
                <ReviewAmount amount={plain(gap.cents)} />
            </p>
        </div>
    );
}
