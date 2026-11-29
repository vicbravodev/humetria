import BarMeter from '@/components/humetria/bar-meter';
import type { CompareBar } from '@/lib/compensation/scenario-draft';
import { cn } from '@/lib/utils';

/** «Frente a tus otros escenarios»: one bar each, in one tone, this one in the accent. Only this account's scenarios (D1). */
export default function ScenarioCompareBars({ bars }: { bars: CompareBar[] }) {
    return (
        <section
            aria-labelledby="scenario-compare-title"
            className="grid gap-3"
        >
            <h3 id="scenario-compare-title" className="font-medium">
                Frente a tus otros escenarios
            </h3>
            <ul className="grid gap-3">
                {bars.map((bar, index) => (
                    <li key={bar.key} className="grid min-w-0 gap-1.5">
                        <span
                            className={cn(
                                'flex min-w-0 justify-between gap-3 text-sm',
                                bar.current
                                    ? 'font-semibold'
                                    : 'text-muted-foreground',
                            )}
                        >
                            <span className="min-w-0 truncate">{bar.name}</span>
                            <span className="shrink-0 tabular-nums">
                                {bar.text}
                            </span>
                        </span>
                        <BarMeter
                            percent={bar.percent}
                            tooltip={`${bar.name}: ${bar.text}`}
                            muted={!bar.current}
                            index={index}
                        />
                    </li>
                ))}
            </ul>
        </section>
    );
}
