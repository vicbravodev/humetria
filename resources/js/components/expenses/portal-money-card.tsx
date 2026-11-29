import SegmentedBar from '@/components/humetria/segmented-bar';
import { mxnText } from '@/lib/mxn';
import { cn } from '@/lib/utils';

/** A part of the bar and its line in the legend: what it is, how much, in which color. */
export type MoneyPart = {
    key: string;
    label: string;
    cents: number;
    tone: string;
};

/** A line of the legend without a bar of its own: a total or what is left. */
export type MoneyLine = { label: string; cents: number; strong?: boolean };

/**
 * The money of an advance on the phone (lienzo PortalComprobar): the figure that matters big, «MXN» smaller after it; a bar
 * of its parts on the scale of what was given, the rest empty; and the legend, each part with its color and its amount.
 */
export default function PortalMoneyCard({
    label,
    cents,
    scale,
    parts,
    lines,
}: {
    label: string;
    cents: number;
    scale: number;
    parts: MoneyPart[];
    lines: { before: MoneyLine[]; after: MoneyLine[] };
}) {
    const used = parts.reduce((sum, part) => sum + part.cents, 0);
    // Past what was given, the parts are the whole bar.
    const whole = Math.max(scale, used, 1);
    const segments = [
        ...parts.map((part) => ({ ...part, value: part.cents })),
        { key: 'rest', label: 'Resto', value: whole - used, tone: 'bg-muted' },
    ].filter((segment) => segment.value > 0);
    const row = (line: MoneyLine, dot: string | null) => (
        <div
            key={line.label}
            className="flex items-baseline justify-between gap-3"
        >
            <dt className="flex items-center gap-2 text-muted-foreground">
                {dot !== null && (
                    <span
                        aria-hidden
                        className={cn('size-2 rounded-mark', dot)}
                    />
                )}
                {line.label}
            </dt>
            <dd
                className={cn(
                    'whitespace-nowrap tabular-nums',
                    line.strong === true && 'font-semibold',
                )}
            >
                {mxnText(line.cents)}
            </dd>
        </div>
    );

    return (
        <section className="flex flex-col gap-3 card p-4">
            <p className="flex flex-col gap-0.5">
                <span className="text-meta text-muted-foreground">{label}</span>
                <span className="text-[28px] leading-[34px] font-semibold whitespace-nowrap tabular-nums">
                    {mxnText(cents)}{' '}
                    <span className="text-meta font-normal text-muted-foreground">
                        MXN
                    </span>
                </span>
            </p>
            <SegmentedBar
                label={`${label} ${mxnText(cents)} MXN`}
                segments={segments.map((segment) => ({
                    key: segment.key,
                    label: segment.label,
                    percent: String((segment.value / whole) * 100),
                    tone: segment.tone,
                }))}
            />
            <dl className="grid gap-1.5 text-sm">
                {lines.before.map((line) => row(line, null))}
                {parts.map((part) =>
                    row({ label: part.label, cents: part.cents }, part.tone),
                )}
                {lines.after.map((line) => row(line, null))}
            </dl>
        </section>
    );
}
