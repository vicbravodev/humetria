import { sparkline } from '@/lib/chart';
import { cn } from '@/lib/utils';

const BOX = { width: 240, height: 48, pad: 4 };

/**
 * A small trend under a KPI (Resumen de Gastos: the last six months): a line from zero up, the area under it and a dot on
 * the last value, as wide as its card. A drawing only: the card says the figures.
 */
export default function TrendLine({
    values,
    tone = 'primary',
}: {
    values: number[];
    tone?: 'primary' | 'destructive';
}) {
    const line = sparkline(values, BOX);

    if (line === null) {
        return null;
    }

    return (
        <svg
            aria-hidden
            viewBox={`0 0 ${BOX.width} ${BOX.height}`}
            preserveAspectRatio="none"
            className={cn(
                'block h-12 w-full',
                tone === 'destructive' ? 'text-destructive' : 'text-chart-1',
            )}
        >
            <polygon points={line.area} fill="currentColor" opacity={0.12} />
            <polyline
                points={line.line}
                fill="none"
                stroke="currentColor"
                strokeWidth={2}
                strokeLinejoin="round"
                vectorEffect="non-scaling-stroke"
            />
            <circle cx={line.dot.x} cy={line.dot.y} r={3} fill="currentColor" />
        </svg>
    );
}
