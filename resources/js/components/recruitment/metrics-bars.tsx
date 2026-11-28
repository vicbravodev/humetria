import BarMeter from '@/components/humetria/bar-meter';
import { cn } from '@/lib/utils';
import type { MetricsBar } from '@/types';

/** A card of Métricas with bars on one scale: its title, what it counts, and each bar with its figure. */
export default function MetricsBars({
    id,
    title,
    description,
    bars,
    className,
}: {
    id: string;
    title: string;
    description: string;
    bars: MetricsBar[];
    className?: string;
}) {
    return (
        <section
            aria-labelledby={id}
            className={cn('flex min-w-0 flex-col gap-6 card p-6', className)}
        >
            <div className="flex flex-col gap-1">
                <h2 id={id} className="text-xl font-semibold">
                    {title}
                </h2>
                <p className="text-sm text-muted-foreground">{description}</p>
            </div>
            {bars.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Nadie se contrató en el periodo.
                </p>
            ) : (
                <ul className="flex flex-col gap-4">
                    {bars.map((bar, index) => (
                        <li key={bar.name} className="flex flex-col gap-2">
                            <div className="flex items-baseline justify-between gap-4 text-sm">
                                <span>{bar.name}</span>
                                <span className="whitespace-nowrap tabular-nums">
                                    <strong className="text-base font-semibold">
                                        {bar.text}
                                    </strong>
                                    {bar.note !== undefined &&
                                        bar.note !== '' && (
                                            <span className="ml-1.5 text-muted-foreground">
                                                {bar.note}
                                            </span>
                                        )}
                                </span>
                            </div>
                            <BarMeter
                                percent={bar.percent}
                                tooltip={`${bar.name}: ${bar.text}`}
                                index={index}
                            />
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
