import type { ScaleRow } from '@/lib/surveys/results-chart';
import { cn } from '@/lib/utils';

/**
 * The five points of a scale, never the colors of risk: 1 the darkest grey, 3 the warm neutral that Clima gives its middle
 * answer, 5 the accent. Each one at 3:1 or more against the card, in light and in dark.
 */
export const SCALE_TONES = [
    'bg-muted-foreground',
    'bg-input',
    'bg-chart-4',
    'bg-chart-2',
    'bg-primary',
];

/** A scale or the rows of a matrix: each with its favorable share and the stacked distribution of its five points. */
export default function ScaleRows({ rows }: { rows: ScaleRow[] }) {
    return (
        <div className="flex flex-col gap-4">
            <ul className="flex flex-col gap-4">
                {rows.map((row) => (
                    <li key={row.label} className="flex flex-col gap-2">
                        <div className="flex items-baseline justify-between gap-4 text-sm">
                            <span className="min-w-0">{row.label}</span>
                            <strong className="text-base font-semibold tabular-nums">
                                {row.favorable} %
                            </strong>
                        </div>
                        <div
                            role="img"
                            aria-label={`${row.label}: ${row.distribution.map((pct, point) => `${point + 1}: ${pct} %`).join(', ')}`}
                            className="flex h-3 w-full gap-0.5 overflow-hidden rounded-full"
                        >
                            {row.distribution.map((pct, point) => (
                                <span
                                    // The five points are always the same five, in order.
                                    key={point}
                                    className={cn(
                                        'block h-full',
                                        SCALE_TONES[point],
                                    )}
                                    style={{ width: `${pct}%` }}
                                />
                            ))}
                        </div>
                    </li>
                ))}
            </ul>
            <ul
                aria-label="Escala"
                className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground"
            >
                {SCALE_TONES.map((tone, point) => (
                    <li key={tone} className="flex items-center gap-2">
                        <span
                            aria-hidden
                            className={cn(
                                'inline-block size-2.5 rounded-mark',
                                tone,
                            )}
                        />
                        {point + 1}
                    </li>
                ))}
                <li>Favorable: 4 y 5</li>
            </ul>
        </div>
    );
}
